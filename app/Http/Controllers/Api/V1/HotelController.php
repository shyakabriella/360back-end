<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\HotelManagement\TenantAccess;
use App\Domain\HotelManagement\TenantManagement;
use App\Http\Requests\HotelManagement\IndexRequest;
use App\Http\Requests\HotelManagement\ProfileRequest;
use App\Http\Resources\HotelManagement\HotelResource;
use App\Models\Hotel;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class HotelController
{
    public function __construct(private TenantManagement $management) {}

    public function index(IndexRequest $request, TenantAccess $access): AnonymousResourceCollection
    {
        $query = $access->visibleHotels(Hotel::query()->with('organization'), $request->user());
        if ($organization = $request->validated('organization')) {
            $query->whereHas('organization', fn (Builder $query) => $query->where('public_id', $organization));
        }

        return HotelResource::collection($request->filter($query, ['status', 'business_type'])
            ->paginate($request->integer('per_page', 20))->appends($request->validated()));
    }

    public function store(ProfileRequest $request): HotelResource
    {
        $organization = Organization::query()->where('public_id', $request->validated('organization'))->firstOrFail();

        return new HotelResource($this->management->registerHotel($request->user(), $organization, $request->safe()->except('organization')));
    }

    public function show(Hotel $hotel): HotelResource
    {
        Gate::authorize('manage', [$hotel, 'hotels.view']);

        return new HotelResource($hotel);
    }

    public function update(ProfileRequest $request, Hotel $hotel): HotelResource
    {
        return new HotelResource($this->management->updateHotel($request->user(), $hotel, 'update', $request->validated()));
    }

    public function activate(Request $request, Hotel $hotel): HotelResource
    {
        return new HotelResource($this->management->updateHotel($request->user(), $hotel, 'activate'));
    }

    public function suspend(Request $request, Hotel $hotel): HotelResource
    {
        return new HotelResource($this->management->updateHotel($request->user(), $hotel, 'suspend'));
    }

    public function destroy(Request $request, Hotel $hotel): Response
    {
        $this->management->updateHotel($request->user(), $hotel, 'delete');

        return response()->noContent();
    }

    public function restore(Request $request, Hotel $hotel): HotelResource
    {
        return new HotelResource($this->management->updateHotel($request->user(), $hotel, 'restore'));
    }
}
