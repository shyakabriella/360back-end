<?php

namespace App\Modules\ApartmentReservation\Services;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\ApartmentReservation;
use App\Models\Hotel;
use App\Models\ReservationGuest;
use App\Models\ReservationHistory;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Modules\ApartmentReservation\Resources\ReservationResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    public function __construct(private ReservationInventory $inventory, private TenantAccess $access) {}

    public function query(Hotel $hotel): Builder
    {
        return ApartmentReservation::where('hotel_id', $hotel->id)->where('organization_id', $hotel->organization_id);
    }

    public function find(Hotel $hotel, string $id, bool $lock = false): ApartmentReservation
    {
        return $this->query($hotel)->where('public_id', $id)->with(['rooms', 'guest'])->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    private function record(ApartmentReservation $booking, ?User $actor, string $action, ?string $reason = null): array
    {
        $details = (new ReservationResource($booking->load(['rooms', 'guest'])))->details();
        ReservationHistory::forceCreate(['apartment_reservation_id' => $booking->id, 'user_id' => $actor?->id, 'action' => $action, 'reason' => $reason, 'snapshot' => $details]);
        ModuleOneAudit::record($actor, 'apartment-reservations.'.$action, $booking->public_id, ['reference' => $booking->reference, 'total_minor' => $booking->total_minor, 'currency' => $booking->currency, 'manual_override' => $booking->approved_by !== null]);

        return $details;
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['reservation' => $message]);
    }

    public function save(Hotel $hotel, User $actor, array $data, ?string $id): array
    {
        return DB::transaction(function () use ($hotel, $actor, $data, $id) {
            if (! $id && $this->query($hotel)->where('submission_id', $data['submission_id'])->lockForUpdate()->first()) {
                $this->reject('This submission has already been saved. Refresh the reservation list.');
            }
            $booking = $id ? $this->find($hotel, $id, true) : null;
            if ($booking && ($booking->expired() || ! in_array($booking->status, ['confirmed', 'pending'], true))) {
                $this->reject('This reservation cannot be changed.');
            }
            $prices = $this->inventory->prices($hotel, $data, $booking);
            $calculated = array_sum(array_column($prices, 'total'));
            if (isset($data['expected_minor']) && (int) $data['expected_minor'] !== $calculated) {
                $this->reject('Rates have changed. Refresh the quote before saving.');
            }
            $preserve = $booking && $booking->approved_by && $booking->start_date === $data['start_date'] && $booking->end_date === $data['end_date'] && $booking->period === $data['period'] && $booking->currency === $data['currency'] && $booking->rooms->pluck('apartment_unit_id')->sort()->values()->all() === array_keys($prices);
            if (isset($data['override_minor'])) {
                $this->access->hotel($actor, $hotel, 'apartment-reservations.override')->authorize();
            }
            if (! $booking) {
                $booking = new ApartmentReservation;
                $booking->hotel_id = $hotel->id;
                $booking->organization_id = $hotel->organization_id;
                $booking->submission_id = $data['submission_id'];
                $booking->status = 'pending';
                $booking->reference = 'RS-'.strtoupper((string) Str::ulid());
                $booking->hold_until = now()->addMinutes(config('apartment_reservations.hold_minutes'));
            }
            if (isset($data['guest_id'])) {
                $guest = ReservationGuest::where('hotel_id', $hotel->id)->where('public_id', $data['guest_id'])->firstOrFail();
            } else {
                $guest = ReservationGuest::forceCreate(['hotel_id' => $hotel->id, 'profile' => array_intersect_key($data, array_flip(['guest_name', 'email', 'telephone', 'nationality', 'address']))]);
            }
            $booking->reservation_guest_id = $guest->id;
            $booking->guest_snapshot = $guest->profile;
            if ($id && isset($data['guest_name']) && isset($data['guest_id'])) {
                $booking->guest_snapshot = array_replace($guest->profile, array_intersect_key($data, array_flip(['guest_name', 'email', 'telephone', 'nationality', 'address'])));
            }
            foreach (['start_date', 'end_date', 'currency', 'period', 'adults', 'children', 'source', 'special_requests', 'internal_notes'] as $key) {
                $booking->$key = $data[$key] ?? null;
            }
            $booking->calculated_minor = $calculated;
            if (! $preserve || isset($data['override_minor'])) {
                $booking->total_minor = $data['override_minor'] ?? $calculated;
                $booking->approved_by = isset($data['override_minor']) ? $actor->id : null;
                $booking->override_reason = $booking->approved_by ? $data['override_reason'] : null;
            }
            if ($booking->expired()) {
                $this->reject('This hold has expired.');
            }
            $booking->saveOrFail();
            $booking->rooms()->whereNotIn('apartment_unit_id', array_keys($prices))->delete();
            foreach ($prices as $unitId => $quote) {
                ReservationUnit::unguarded(fn () => ReservationUnit::updateOrCreate(['apartment_reservation_id' => $booking->id, 'apartment_unit_id' => $unitId], ['quote' => $quote]));
            }

            return $this->record($booking, $actor, $id ? 'updated' : 'created', $booking->override_reason);
        });
    }

    public function transition(Hotel $hotel, User $actor, string $id, string $action, ?string $reason): array
    {
        return DB::transaction(function () use ($hotel, $actor, $id, $action, $reason) {
            $b = $this->find($hotel, $id, true);
            if ($b->expired() || ! in_array($b->status, ['pending', 'confirmed'], true)) {
                $this->reject('This booking is closed or its hold has expired.');
            }
            if ($action === 'confirm') {
                if ($b->status !== 'pending') {
                    $this->reject('Already confirmed.');
                }
                $this->inventory->lock($b->rooms->map(fn ($r) => $r->quote['unit']['public_id'])->all(), $b->start_date, $b->end_date, $b->id);
                if ($b->expired()) {
                    $this->reject('Hold expired.');
                }
                $b->confirmed_at = now();
                $b->status = 'confirmed';
            } elseif ($action === 'no_show') {
                if ($b->status !== 'confirmed' || $b->start_date > now('Africa/Kigali')->toDateString()) {
                    $this->reject('Only confirmed arrivals due today or earlier may be marked as no-show.');
                }
                $b->status = 'no_show';
            } else {
                $b->status = 'cancelled';
            }
            $b->hold_until = null;
            $b->saveOrFail();

            return $this->record($b, $actor, $b->status, $reason);
        });
    }

    public function expire(Hotel $hotel): void
    {
        $this->query($hotel)->where('status', 'pending')->where('hold_until', '<=', now())->select('id')->chunkById(100, function ($rows) use ($hotel) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, $hotel) {
                    $b = $this->query($hotel)->lockForUpdate()->find($row->id);
                    if ($b?->expired()) {
                        $b->status = 'cancelled';
                        $b->hold_until = null;
                        $b->saveOrFail();
                        $this->record($b, null, 'expired', 'Temporary hold expired.');
                    }
                }, 3);
            }
        });
    }
}
