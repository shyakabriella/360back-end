<?php

namespace App\Modules\ApartmentAmenity\Controllers;

use App\Models\AmenityHistory;
use App\Models\Hotel;
use App\Modules\ApartmentAmenity\Requests\AmenityRequest;
use App\Modules\ApartmentAmenity\Requests\AssignmentRequest;
use App\Modules\ApartmentAmenity\Resources\AmenityResource;
use App\Modules\ApartmentAmenity\Services\AmenityService;
use App\Modules\ApartmentUnit\Services\ApartmentUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AmenityController
{
    public function __construct(private AmenityService $service) {}

    public function index(Hotel $hotel, ApartmentUnitService $units): JsonResponse
    {
        return response()->json(['data' => AmenityResource::collection($this->service->items($hotel)->get()),
            'groups' => $this->service->groups($hotel)->orderBy('display_order')->orderBy('name')->get(['public_id', 'name', 'description', 'display_order']),
            'categories' => $this->service->categories($hotel)->orderBy('name')->get(['public_id', 'name']),
            'units' => $units->query()->with('category')->orderBy('unit_number')->get()->map(fn ($u) => ['public_id' => $u->public_id, 'name' => $u->unit_number, 'category' => $u->category?->public_id])]);
    }

    public function save(AmenityRequest $request, Hotel $hotel, ?string $subject = null): JsonResponse
    {
        return response()->json(['data' => $this->service->save($hotel, $request->user(), $subject, $request->validated())], $subject ? 200 : 201);
    }

    public function group(AmenityRequest $request, Hotel $hotel, ?string $subject = null): JsonResponse
    {
        return response()->json(['data' => $this->service->save($hotel, $request->user(), $subject, $request->validated(), true)], $subject ? 200 : 201);
    }

    public function toggle(Request $request, Hotel $hotel, string $subject): JsonResponse
    {
        return response()->json(['data' => $this->service->change($hotel, $request->user(), $subject, $request->routeIs('amenities.activate') ? 'activate' : 'deactivate')]);
    }

    public function assign(AssignmentRequest $request, Hotel $hotel, string $subject): JsonResponse
    {
        return response()->json(['data' => $this->service->change($hotel, $request->user(), $subject, 'assign', $request->validated())]);
    }

    public function history(Hotel $hotel, string $subject): JsonResponse
    {
        $entries = AmenityHistory::where('hotel_id', $hotel->id)->where('subject', $subject)->with('user')->latest('id')->get();
        abort_if($entries->isEmpty(), 404);

        return response()->json(['data' => $entries->map(fn ($e) => $e->only(['before', 'after', 'action', 'created_at']) + ['actor' => $e->user?->name])]);
    }

    public function published(Request $request, Hotel $hotel): AnonymousResourceCollection
    {
        $params = $request->validate(['unit_public_id' => 'sometimes|ulid|prohibits:category_public_id', 'category_public_id' => 'sometimes|ulid']);

        return AmenityResource::collection($this->service->published($hotel, $params));
    }
}
