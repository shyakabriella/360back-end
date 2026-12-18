<?php

namespace App\Modules\ApartmentFrontDesk\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\ApartmentStay;
use App\Models\ApartmentUnit;
use App\Models\Hotel;
use App\Models\ReservationHistory;
use App\Models\StayEvent;
use App\Models\UnitCleaning;
use App\Models\User;
use App\Modules\ApartmentPricing\Services\PriceCalculator;
use App\Modules\ApartmentReservation\Resources\ReservationResource;
use App\Modules\ApartmentReservation\Services\ReservationInventory;
use App\Modules\ApartmentReservation\Services\ReservationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StayService
{
    public function __construct(private ReservationService $bookings, private ReservationInventory $inventory, private PriceCalculator $prices, private TenantAccess $access) {}

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['stay' => $message]);
    }

    public function get(Hotel $hotel, string $id, bool $lock = false): ApartmentStay
    {
        $stay = ApartmentStay::where('hotel_id', $hotel->id)->where('public_id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->with(['room.unit', 'room.reservation'])->firstOrFail();
        if ($lock && $stay->departed_at) {
            $this->reject('This apartment has already been checked out.');
        }

        return $stay;
    }

    private function approval(Hotel $hotel, User $user, string $permission, ?string $reason): void
    {
        $this->access->hotel($user, $hotel, 'front-desk.'.$permission)->authorize();
        if (! filled($reason)) {
            $this->reject('An approval reason is required.');
        }
    }

    private function record(ApartmentStay $s, User $actor, string $action, array $details = []): ApartmentStay
    {
        StayEvent::forceCreate(['apartment_stay_id' => $s->id, 'user_id' => $actor->id, 'action' => $action, 'details' => $details]);
        ModuleOneAudit::record($actor, 'front-desk.'.$action, $s->public_id, ['reservation' => $s->room->reservation->public_id, 'unit' => $s->room->unit->public_id]);

        return $s;
    }

    private function sync(ApartmentStay $s, User $actor, string $action): void
    {
        $b = $s->room->reservation;
        $remaining = $b->rooms()->whereDoesntHave('stay', fn ($q) => $q->whereNotNull('departed_at'))->exists();
        $b->status = $remaining ? 'checked_in' : 'checked_out';
        $b->saveOrFail();
        ReservationHistory::forceCreate(['apartment_reservation_id' => $b->id, 'user_id' => $actor->id, 'action' => $action, 'reason' => 'Apartment '.$s->room->unit->unit_number, 'snapshot' => (new ReservationResource($b->load(['guest', 'rooms'])))->details()]);
    }

    private function ready(ApartmentUnit $unit): void
    {
        if (ApartmentStay::where('active_unit_id', $unit->id)->lockForUpdate()->first()) {
            $this->reject('This apartment is still occupied.');
        }
        if (UnitCleaning::where('apartment_unit_id', $unit->id)->whereNull('completed_at')->lockForUpdate()->first()) {
            $this->reject('Cleaning must be confirmed before occupancy.');
        }
    }

    private function capacity(ApartmentUnit $unit, array $names): void
    {
        $max = $unit->max_guests ?? $unit->category?->max_guests;
        if ($max !== null && count($names) + 1 > $max) {
            $this->reject('The registered guests exceed the apartment capacity.');
        }
    }

    private function dirty(ApartmentStay $s): void
    {
        UnitCleaning::forceCreate(['hotel_id' => $s->hotel_id, 'apartment_stay_id' => $s->id, 'apartment_unit_id' => $s->active_unit_id]);
    }

    private function addCharge(Hotel $h, ApartmentStay $s, User $actor, array $data, string $type): void
    {
        if (! isset($data['charge_minor'])) {
            return;
        }
        $this->approval($h, $actor, 'charge', $data['charge_reason'] ?? null);
        $charge = ['amount' => (int) $data['charge_minor'], 'reason' => $data['charge_reason'], 'type' => $type, 'at' => now()->toISOString(), 'approved_by' => $actor->name];
        $s->charges = [...$s->charges, $charge];
        $s->saveOrFail();
        $this->record($s, $actor, 'charge', $charge);
    }

    public function arrive(Hotel $h, User $actor, string $id, array $data): ApartmentStay
    {
        $b = $this->bookings->find($h, $id, true);
        $now = CarbonImmutable::now('Africa/Kigali');
        $today = $now->toDateString();
        if (! in_array($b->status, ['confirmed', 'checked_in'], true) || $today >= $b->end_date) {
            $this->reject('Only current confirmed reservations can check in.');
        }
        $room = $b->rooms()->whereHas('unit', fn ($q) => $q->where('public_id', $data['unit_id']))->lockForUpdate()->firstOrFail();
        if ($room->stay()->exists()) {
            $this->reject('This reservation apartment has already checked in.');
        }
        $early = $now < CarbonImmutable::parse($b->start_date.' '.config('apartment_front_desk.arrival'), 'Africa/Kigali');
        if ($early) {
            $this->approval($h, $actor, 'early', $data['reason'] ?? null);
        }
        $unit = $this->inventory->lock([$data['unit_id']], $today, $b->end_date, $b->id)->first();
        $this->ready($unit);
        $this->capacity($unit, $data['companions'] ?? []);
        $s = new ApartmentStay;
        $s->hotel_id = $h->id;
        $s->reservation_unit_id = $room->id;
        $s->active_unit_id = $unit->id;
        $s->start_date = $today;
        $s->end_date = $b->end_date;
        $s->arrived_at = $now->setTimezone(config('app.timezone'));
        $s->expected_at = CarbonImmutable::parse($b->end_date.' '.config('apartment_front_desk.departure'), 'Africa/Kigali')->setTimezone(config('app.timezone'));
        $s->identity = ['type' => $data['identity_type'], 'number' => $data['identity_number'], 'verified_by' => $actor->name];
        $s->registration = ['keys' => $data['keys'], 'requests' => $data['requests'] ?? null, 'notes' => $data['notes'] ?? null, 'early' => $early, 'arrival_unit' => $unit->unit_number];
        $s->companions = $data['companions'] ?? [];
        $s->extensions = [];
        $s->charges = [];
        $s->saveOrFail();
        $this->sync($s, $actor, 'checked_in');
        $this->addCharge($h, $s, $actor, $data, $early ? 'early_check_in' : 'arrival');
        $this->record($s, $actor, 'checked_in', ['unit' => $unit->unit_number, 'early' => $early, 'reason' => $data['reason'] ?? null, 'keys' => $data['keys'], 'companions' => $s->companions]);
        if (isset($data['document'])) {
            $file = $data['document'];
            $path = 'front-desk/'.Str::uuid().'.enc';
            $s->document = ['path' => $path, 'mime' => $file->getMimeType()];
            $s->saveOrFail();
            if (! Storage::disk('local')->put($path, Crypt::encryptString($file->get()), 'private')) {
                $this->reject('The identity document could not be stored.');
            }
        }

        return $s;
    }

    public function depart(Hotel $h, User $actor, string $id, array $data): ApartmentStay
    {
        $s = $this->get($h, $id, true);
        $now = CarbonImmutable::now('Africa/Kigali');
        $late = $s->expected_at->lt($now);
        $early = $now->toDateString() < $s->end_date;
        if ($late) {
            $this->approval($h, $actor, 'late', $data['reason'] ?? null);
        }
        if ($early) {
            $this->approval($h, $actor, 'early', $data['reason'] ?? null);
        }
        if (! $data['keys_returned']) {
            $this->approval($h, $actor, 'exception', $data['reason'] ?? null);
        }
        $this->addCharge($h, $s, $actor, $data, $late ? 'late_checkout' : ($early ? 'early_departure' : 'checkout'));
        $this->dirty($s);
        $s->departed_at = $now->setTimezone(config('app.timezone'));
        $s->active_unit_id = null;
        $s->inspection = ['condition' => $data['condition'], 'damage' => $data['damage'] ?? null, 'missing' => $data['missing'] ?? null, 'keys_returned' => (bool) $data['keys_returned'], 'late' => $late, 'early' => $early, 'reason' => $data['reason'] ?? null];
        $s->saveOrFail();
        $this->sync($s, $actor, 'checked_out');

        return $this->record($s, $actor, 'checked_out', $s->inspection);
    }

    public function transfer(Hotel $h, User $actor, string $id, array $data): ApartmentStay
    {
        $s = $this->get($h, $id, true);
        $room = $s->room;
        $b = $room->reservation;
        $today = now('Africa/Kigali')->toDateString();
        if ($today >= $s->end_date) {
            $this->reject('Extend the stay before transferring on or after the departure date.');
        }
        $unit = $this->inventory->lock([$data['unit_id']], $today, $s->end_date, $b->id)->first();
        if ($b->rooms()->where('apartment_unit_id', $unit->id)->exists()) {
            $this->reject('Choose another apartment outside this reservation.');
        }
        $this->ready($unit);
        $this->capacity($unit, $s->companions);
        $from = $room->unit->unit_number;
        $this->dirty($s);
        $room->unit()->associate($unit);
        $room->saveOrFail();
        $s->active_unit_id = $unit->id;
        $s->start_date = $today;
        $s->registration = array_replace($s->registration, ['keys' => $data['keys']]);
        $s->saveOrFail();
        $this->sync($s, $actor, 'transferred');

        return $this->record($s, $actor, 'transferred', ['from' => $from, 'to' => $unit->unit_number, 'keys' => $data['keys'], 'reason' => $data['reason']]);
    }

    public function extend(Hotel $h, User $actor, string $id, array $data): ApartmentStay
    {
        $s = $this->get($h, $id, true);
        $room = $s->room;
        $b = $room->reservation;
        $end = $data['end_date'];
        if ($end <= $s->end_date || $end <= now('Africa/Kigali')->toDateString()) {
            $this->reject('Choose a later departure date.');
        }
        $this->inventory->lock([$room->unit->public_id], $s->end_date, $end, $b->id);
        $quote = $this->prices->quote($h, ['unit_public_id' => $room->unit->public_id, 'start_date' => $s->end_date, 'end_date' => $end, 'currency' => $b->currency, 'period' => $b->period], $b->id);
        if ($quote['total'] <= 0) {
            $this->reject('A positive extension rate is required.');
        }
        $quote['reason'] = $data['reason'];
        $quote['from'] = $s->end_date;
        $quote['to'] = $end;
        $s->extensions = [...$s->extensions, $quote];
        $s->end_date = $end;
        $s->expected_at = CarbonImmutable::parse($end.' '.config('apartment_front_desk.departure'), 'Africa/Kigali')->setTimezone(config('app.timezone'));
        $s->saveOrFail();
        $this->sync($s, $actor, 'extended');

        return $this->record($s, $actor, 'extended', ['to' => $end, 'reason' => $data['reason'], 'amount' => $quote['total']]);
    }

    public function guests(Hotel $h, User $actor, string $id, array $data): ApartmentStay
    {
        $s = $this->get($h, $id, true);
        $names = $data['companions'] ?? [];
        $this->capacity($s->room->unit, $names);
        $s->companions = $names;
        $s->saveOrFail();

        return $this->record($s, $actor, 'guests', ['names' => $names, 'reason' => $data['reason']]);
    }

    public function charge(Hotel $h, User $actor, string $id, array $data): ApartmentStay
    {
        $s = $this->get($h, $id, true);
        $this->addCharge($h, $s, $actor, $data, 'additional');

        return $s;
    }

    public function clean(Hotel $h, User $actor, string $id): void
    {
        $row = UnitCleaning::where('hotel_id', $h->id)->where('public_id', $id)->whereNull('completed_at')->lockForUpdate()->firstOrFail();
        $row->completed_at = now();
        $row->saveOrFail();
        $this->record(ApartmentStay::findOrFail($row->apartment_stay_id), $actor, 'cleaned', ['unit' => $row->unit->unit_number]);
    }
}
