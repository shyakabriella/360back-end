<?php

namespace App\Modules\ServiceTime\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TargetConfiguration
{
    public function history(?int $hotel): Builder
    {
        return DB::table('service_time_targets')->where('service_time_targets.hotel_id', $hotel);
    }

    public function append(?int $hotel, int $actor, array $input): object
    {
        return DB::transaction(function () use ($hotel, $actor, $input): object {
            $scope = ['hotel_id' => $hotel, 'outlet_id' => null, 'department_id' => null, 'station_id' => null];
            foreach (['outlet' => 'outlets', 'department' => 'departments', 'station' => 'outlet_preparation_stations'] as $field => $table) {
                if (! isset($input[$field])) {
                    continue;
                }

                $row = DB::table($table)->where('hotel_id', $hotel)->where('public_id', $input[$field])
                    ->whereNull('deleted_at')->where('status', 'active')->lockForUpdate()->first();
                if ($hotel === null || $row === null || ($field === 'station' && $scope['outlet_id'] !== null && $row->outlet_id !== $scope['outlet_id'])) {
                    throw ValidationException::withMessages([$field => 'Scope is unavailable.']);
                }

                $scope[$field.'_id'] = $row->id;
                if ($field === 'station') {
                    $scope['outlet_id'] = $row->outlet_id;
                }
            }

            $id = DB::table('service_time_targets')->insertGetId($scope + [
                'public_id' => (string) Str::ulid(), 'measurement_type' => $input['measurement_type'],
                'category' => $input['category'] ?? '*', 'duration_seconds' => $input['duration_seconds'],
                'active' => $input['active'] ?? true, 'effective_at' => Timing::instant($input['effective_at'] ?? now()),
                'recorded_by' => $actor, 'created_at' => now(),
            ]);

            return DB::table('service_time_targets')->find($id);
        }, 3);
    }
}
