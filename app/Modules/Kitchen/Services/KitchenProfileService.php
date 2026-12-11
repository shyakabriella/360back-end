<?php

namespace App\Modules\Kitchen\Services;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\User;
use App\Modules\Kitchen\Contracts\KitchenWorkloadVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class KitchenProfileService
{
    public function __construct(
        private KitchenOperationalRules $rules
    ) {}

    public function lockStation(
        Hotel $hotel,
        Outlet $outlet,
        int $stationId
    ): OutletPreparationStation {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'Kitchen station locking requires a transaction.'
            );
        }

        Hotel::query()
            ->lockForUpdate()
            ->findOrFail($hotel->id);

        Outlet::query()
            ->where('hotel_id', $hotel->id)
            ->lockForUpdate()
            ->findOrFail($outlet->id);

        return OutletPreparationStation::query()
            ->where('hotel_id', $hotel->id)
            ->where('outlet_id', $outlet->id)
            ->lockForUpdate()
            ->findOrFail($stationId);
    }

    public function lockProfile(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile
    ): KitchenStationProfile {
        $station = $this->lockStation(
            $hotel,
            $outlet,
            $profile->preparation_station_id
        );

        return KitchenStationProfile::query()
            ->where('preparation_station_id', $station->id)
            ->lockForUpdate()
            ->findOrFail($profile->id);
    }

    public function validateSettings(
        array $data
    ): array {
        return Validator::make($data, [

            'maximum_concurrent_tickets' => [
                'sometimes',
                'integer',
                'min:1',
                'max:200',
            ],

            'default_preparation_minutes' => [
                'sometimes',
                'integer',
                'min:1',
                'max:480',
            ],

            'acceptance_required' => [
                'sometimes',
                'boolean',
            ],

            'estimate_required' => [
                'sometimes',
                'boolean',
            ],

            'automatic_priority_enabled' => [
                'sometimes',
                'boolean',
            ],

            'status' => ['prohibited'],

            'operational_status' => ['prohibited'],

            'preparation_station_id' => ['prohibited'],

        ])->validate();
    }

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        User $actor,
        array $data = []
    ): KitchenStationProfile {
        $data = $this->validateSettings($data);

        return DB::transaction(function () use (
            $hotel, $outlet, $station, $actor, $data
        ) {
            $station = $this->lockStation(
                $hotel,
                $outlet,
                $station->id
            );

            Gate::forUser($actor)->authorize(
                'kitchen.profiles.create',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            abort_unless(
                $outlet->fresh()?->isActive(),
                422,
                'Outlet must be active.'
            );

            if (
                $station->status !== 'active' ||
                ! $this->rules->supportsStationType(
                    $station->type
                )
            ) {
                throw ValidationException::withMessages([
                    'station' => 'Station is not an eligible kitchen station.',
                ]);
            }

            if (
                KitchenStationProfile::query()
                    ->where(
                        'preparation_station_id',
                        $station->id
                    )->exists()
            ) {
                throw ValidationException::withMessages([
                    'station' => 'Kitchen profile already exists.',
                ]);
            }

            $profile = new KitchenStationProfile;

            $profile->forceFill([
                ...config('kitchen.defaults'),
                ...$data,

                'preparation_station_id' => $station->id,

                'status' => 'active',

                'operational_status' => 'closed',

                'operational_status_changed_at' => now(),

                'created_by' => $actor->id,

                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }

    public function update(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        User $actor,
        array $data
    ): KitchenStationProfile {
        $data = $this->validateSettings($data);

        return DB::transaction(function () use (
            $hotel, $outlet, $profile, $actor, $data
        ) {
            $profile = $this->lockProfile(
                $hotel,
                $outlet,
                $profile
            );

            Gate::forUser($actor)->authorize(
                'kitchen.profiles.update',
                [$hotel, $outlet]
            );

            abort_unless(
                $actor->fresh()?->isActive(),
                403
            );

            if (
                isset($data['maximum_concurrent_tickets']) &&
                $data['maximum_concurrent_tickets'] <
                    $profile->maximum_concurrent_tickets
            ) {
                $contract = KitchenWorkloadVerifier::class;

                if (! app()->bound($contract)) {
                    throw ValidationException::withMessages([
                        'capacity' => 'Kitchen workload cannot yet be verified.',
                    ]);
                }

                $count = app($contract)
                    ->activeTicketCount($profile);

                if (
                    $count < 0 ||
                    $data['maximum_concurrent_tickets'] < $count
                ) {
                    throw ValidationException::withMessages([
                        'capacity' => 'Capacity cannot be below active preparation workload.',
                    ]);
                }
            }

            unset(
                $data['status'],
                $data['operational_status'],
                $data['preparation_station_id']
            );

            $profile->forceFill([
                ...$data,
                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }
}
