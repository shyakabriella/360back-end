<?php

namespace App\Modules\Authentication\Controllers;

use App\Domain\HotelManagement\ModuleOneAudit;
use App\Domain\HotelManagement\TenantAccess;
use App\Http\Resources\HotelManagement\HotelResource;
use App\Models\Hotel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HotelContextController
{
    public function __construct(private TenantAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $hotels = $this->access->discoverableHotels($user)->orderBy('hotels.id')->paginate(20);
        $current = $user->currentAccessToken()->selected_hotel_id;

        return HotelResource::collection($hotels)->additional([
            'selected_hotel' => $current === null ? null : $this->access->discoverableHotels($user)->whereKey($current)->value('hotels.public_id'),
        ])->response();
    }

    public function select(Request $request, Hotel $hotel): JsonResponse
    {
        $user = $request->user();

        return DB::transaction(function () use ($user, $hotel): JsonResponse {
            $property = $this->access->discoverableHotels($user)->whereKey($hotel->getKey())->firstOrFail();
            $token = $user->tokens()->lockForUpdate()->findOrFail($user->currentAccessToken()->getKey());
            $token->forceFill(['selected_hotel_id' => $property->getKey()])->save();
            ModuleOneAudit::record($user, 'auth.hotel.selected', $property->public_id);

            return response()->json(['data' => [
                'hotel' => new HotelResource($property),
                'roles' => $this->access->roleSummaries($user, $property),
                'permissions' => $this->access->permissions($user, $property->organization, $property)->sort()->values(),
                'membership' => $this->membership($property, $user->getKey()),
            ]]);
        }, 3);
    }

    private function membership(Hotel $hotel, int $userId): array
    {
        $organization = $hotel->organization->members()->where('user_id', $userId)->where('status', 'active')->value('public_id');
        $property = $organization === null ? null : $hotel->members()->where('user_id', $userId)->where('status', 'active')->value('public_id');

        return ['organization' => $organization, 'hotel' => $property];
    }
}
