<?php

namespace App\Modules\ApartmentReservation\Controllers;

use App\Models\Hotel;
use App\Models\ReservationGuest;
use App\Modules\ApartmentReservation\Requests\InventoryRequest;
use App\Modules\ApartmentReservation\Requests\ReservationRequest;
use App\Modules\ApartmentReservation\Resources\ReservationResource;
use App\Modules\ApartmentReservation\Services\ReservationInventory;
use App\Modules\ApartmentReservation\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReservationController
{
    public function __construct(private ReservationService $service) {}

    public function index(Request $request, Hotel $hotel): AnonymousResourceCollection
    {
        $data = $request->validate(['page' => 'integer|min:1', 'per_page' => 'integer|min:1|max:100']);

        return ReservationResource::collection($this->service->query($hotel)->with('rooms')->latest('id')->paginate($data['per_page'] ?? 25))->additional(['hold_minutes' => config('apartment_reservations.hold_minutes')]);
    }

    public function show(Hotel $hotel, string $subject): JsonResponse
    {
        return response()->json(['data' => (new ReservationResource($this->service->find($hotel, $subject)))->details()]);
    }

    public function inventory(InventoryRequest $request, Hotel $hotel, ReservationInventory $inventory): JsonResponse
    {
        $fields = $request->validated();
        $booking = isset($fields['editing']) ? $this->service->find($hotel, $fields['editing']) : null;

        return response()->json($inventory->eligible($hotel, $fields, $booking) + ['hold_minutes' => config('apartment_reservations.hold_minutes')]);
    }

    public function guests(Hotel $hotel): JsonResponse
    {
        return response()->json(['data' => ReservationGuest::where('hotel_id', $hotel->id)->latest('id')->get()->map(fn ($g) => ['public_id' => $g->public_id, 'name' => $g->profile['guest_name'], 'suffix' => substr($g->profile['telephone'] ?? '', -4)])]);
    }

    public function save(ReservationRequest $request, Hotel $hotel, ?string $subject = null): JsonResponse
    {
        return response()->json(['data' => $this->service->save($hotel, $request->user(), $request->validated(), $subject)], $subject ? 200 : 201);
    }

    public function transition(Request $request, Hotel $hotel, string $subject): JsonResponse
    {
        $action = match ($request->route()->getName()) {
            'reservations.confirm' => 'confirm','reservations.cancel' => 'cancel','reservations.no_show' => 'no_show'
        };
        $data = $request->validate(['reason' => [$action === 'confirm' ? 'nullable' : 'required', 'string', 'max:1000']]);

        return response()->json(['data' => $this->service->transition($hotel, $request->user(), $subject, $action, $data['reason'] ?? null)]);
    }

    public function history(Hotel $hotel, string $subject): JsonResponse
    {
        $entries = $this->service->find($hotel, $subject)->histories()->with('actor')->latest('id')->get();

        return response()->json(['data' => $entries->map(fn ($entry) => $entry->only(['action', 'reason', 'created_at', 'snapshot']) + ['actor' => $entry->actor?->name])]);
    }
}
