<?php

namespace App\Modules\ApartmentFrontDesk\Controllers;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Models\Hotel;
use App\Models\ReservationUnit;
use App\Models\UnitCleaning;
use App\Modules\ApartmentFrontDesk\Requests\ArrivalRequest;
use App\Modules\ApartmentFrontDesk\Requests\DepartureRequest;
use App\Modules\ApartmentFrontDesk\Resources\StayResource;
use App\Modules\ApartmentFrontDesk\Services\StayService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class FrontDeskController
{
    public function __construct(private StayService $service) {}

    public function index(Hotel $hotel, ApartmentUnitService $units): JsonResponse
    {
        $rows = ReservationUnit::whereHas('reservation', fn ($q) => $q->where('hotel_id', $hotel->id)->whereIn('status', ['confirmed', 'checked_in', 'checked_out']))->with(['reservation', 'unit', 'stay'])->latest('id')->get();
        $cleaning = UnitCleaning::where('hotel_id', $hotel->id)->whereNull('completed_at')->with('unit')->get();
        $occupied = $rows->pluck('stay.active_unit_id')->filter();

        return response()->json(['data' => $rows->map(function ($row) {
            $b = $row->reservation;
            $s = $row->stay;

            return ['booking_id' => $b->public_id, 'reference' => $b->reference, 'guest_name' => $b->guest_snapshot['guest_name'], 'telephone' => $b->guest_snapshot['telephone'] ?? null,
                'unit_number' => $row->unit->unit_number, 'unit_id' => $row->unit->public_id, 'status' => ! $s ? 'expected' : ($s->departed_at ? 'departed' : 'occupied'),
                'id' => $s?->public_id, 'start_date' => $s?->start_date ?? $b->start_date, 'end_date' => $s?->end_date ?? $b->end_date,
                'arrived_at' => $s?->arrived_at?->toISOString(), 'expected_at' => $s?->expected_at?->toISOString(), 'departed_at' => $s?->departed_at?->toISOString(),
                'overdue' => $s && ! $s->departed_at && $s->expected_at->isPast(), 'currency' => $b->currency, 'total' => $b->total_minor,
                'requests' => $s ? null : $b->special_requests, 'notes' => $s ? null : $b->internal_notes, 'companions' => $s?->companions ?? []];
        }),
            'cleaning' => $cleaning->map(fn ($c) => ['id' => $c->public_id, 'unit_id' => $c->apartment_unit_id, 'number' => $c->unit->unit_number]),
            'units' => $units->query()->orderBy('unit_number')->get()->map(fn ($u) => ['id' => $u->public_id, 'number' => $u->unit_number, 'status' => $occupied->contains($u->id) ? 'occupied' : ($cleaning->contains('apartment_unit_id', $u->id) ? 'cleaning' : $u->operational_status)]),
            'arrival' => config('apartment_front_desk.arrival'), 'departure' => config('apartment_front_desk.departure'), 'today' => now('Africa/Kigali')->toDateString(), 'time' => now('Africa/Kigali')->format('H:i')]);
    }

    public function show(Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->get($hotel, $subject));
    }

    public function arrive(ArrivalRequest $request, Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->arrive($hotel, $request->user(), $subject, $request->validated()));
    }

    public function depart(DepartureRequest $request, Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->depart($hotel, $request->user(), $subject, $request->validated()));
    }

    public function transfer(Request $request, Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->transfer($hotel, $request->user(), $subject, $request->validate(['unit_id' => 'required|ulid', 'keys' => 'required|string|max:250', 'reason' => 'required|string|max:1000'])));
    }

    public function extend(Request $request, Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->extend($hotel, $request->user(), $subject, $request->validate(['end_date' => 'required|date_format:Y-m-d', 'reason' => 'required|string|max:1000'])));
    }

    public function guests(Request $request, Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->guests($hotel, $request->user(), $subject, $request->validate(['companions' => 'nullable|array|max:100', 'companions.*' => 'required|string|max:160|distinct:ignore_case', 'reason' => 'required|string|max:1000'])));
    }

    public function charge(Request $request, Hotel $hotel, string $subject): StayResource
    {
        return new StayResource($this->service->charge($hotel, $request->user(), $subject, $request->validate(['charge_minor' => 'required|integer|min:1|max:999999999999', 'charge_reason' => 'required|string|max:500'])));
    }

    public function clean(Request $request, Hotel $hotel, string $subject): JsonResponse
    {
        $request->validate(['confirmed' => 'required|accepted']);
        $this->service->clean($hotel, $request->user(), $subject);

        return response()->json(['message' => 'Cleaning confirmed.']);
    }

    public function history(Request $request, Hotel $hotel, string $subject): JsonResponse
    {
        $s = $this->service->get($hotel, $subject);
        ModuleOneAudit::record($request->user(), 'front-desk.history', $subject);

        return response()->json(['data' => $s->events()->with('actor')->latest('id')->get()->map(fn ($e) => $e->only(['action', 'details', 'created_at']) + ['actor' => $e->actor?->name])]);
    }

    public function identity(Request $request, Hotel $hotel, string $subject): JsonResponse
    {
        $s = $this->service->get($hotel, $subject);
        ModuleOneAudit::record($request->user(), 'front-desk.identity', $subject);

        return response()->json(['data' => $s->identity]);
    }

    public function document(Request $request, Hotel $hotel, string $subject): Response
    {
        $s = $this->service->get($hotel, $subject);
        $doc = $s->document;
        abort_unless($doc && Storage::disk('local')->exists($doc['path']), 404);
        ModuleOneAudit::record($request->user(), 'front-desk.document', $subject);

        return response(Crypt::decryptString(Storage::disk('local')->get($doc['path'])), 200, ['Content-Type' => $doc['mime'], 'Content-Disposition' => 'attachment', 'X-Content-Type-Options' => 'nosniff']);
    }
}
