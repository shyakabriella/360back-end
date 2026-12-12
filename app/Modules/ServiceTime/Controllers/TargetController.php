<?php

namespace App\Modules\ServiceTime\Controllers;

use App\Modules\ServiceTime\Contracts\ServiceTimeAccess;
use App\Modules\ServiceTime\Requests\TargetInput;
use App\Modules\ServiceTime\Resources\TargetResource;
use App\Modules\ServiceTime\Services\TargetConfiguration;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TargetController
{
    public function __construct(private ServiceTimeAccess $access, private TargetConfiguration $targets) {}

    public function index(Request $request, ?string $hotel = null): AnonymousResourceCollection
    {
        $hotelId = $this->authorizeScope($request, $hotel, 'service-time.target-history');

        return TargetResource::collection($this->withScope($this->targets->history($hotelId))
            ->orderByDesc('service_time_targets.id')->cursorPaginate(25));
    }

    public function store(TargetInput $request, ?string $hotel = null): JsonResponse
    {
        $hotelId = $this->authorizeScope($request, $hotel, 'service-time.manage-targets');
        $target = $this->targets->append($hotelId, $request->user()->id, $request->validated());
        $record = $this->withScope($this->targets->history($hotelId))->where('service_time_targets.id', $target->id)->first();

        return (new TargetResource($record))->response()->setStatusCode(201);
    }

    private function authorizeScope(Request $request, ?string $hotel, string $permission): ?int
    {
        if ($hotel === null) {
            $this->access->platform($request->user(), $permission);

            return null;
        }

        return $this->access->hotel($request->user(), $hotel, $permission);
    }

    private function withScope(Builder $query): Builder
    {
        return $query
            ->leftJoin('outlets', 'outlets.id', '=', 'service_time_targets.outlet_id')
            ->leftJoin('departments', 'departments.id', '=', 'service_time_targets.department_id')
            ->leftJoin('outlet_preparation_stations as stations', 'stations.id', '=', 'service_time_targets.station_id')
            ->select('service_time_targets.*', 'outlets.public_id as outlet_public_id',
                'departments.public_id as department_public_id', 'stations.public_id as station_public_id');
    }
}
