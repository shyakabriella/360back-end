<?php

namespace App\Modules\ServiceTime\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class TargetResolver
{
    public function resolve(array $scope, string $type, string $category, CarbonImmutable $start): ?stdClass
    {
        $scopes = [
            ...($scope['station_id'] !== null ? [[$scope['hotel_id'], $scope['outlet_id'], null, $scope['station_id']]] : []),
            ...($scope['department_id'] !== null ? [[$scope['hotel_id'], null, $scope['department_id'], null]] : []),
            [$scope['hotel_id'], $scope['outlet_id'], null, null],
            [$scope['hotel_id'], null, null, null],
            [null, null, null, null],
        ];

        foreach ($scopes as [$hotel, $outlet, $department, $station]) {
            foreach (array_unique([$category, '*']) as $match) {
                $target = DB::table('service_time_targets')
                    ->where(['hotel_id' => $hotel, 'outlet_id' => $outlet, 'department_id' => $department,
                        'station_id' => $station, 'measurement_type' => $type, 'category' => $match])
                    ->where('effective_at', '<=', $start)->orderByDesc('effective_at')->orderByDesc('id')->first();
                if ($target?->active) {
                    return $target;
                }
            }
        }

        return null;
    }
}
