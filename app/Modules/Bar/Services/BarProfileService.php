<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\User;
use App\Modules\Bar\Contracts\BarWorkloadVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class BarProfileService
{
    public function __construct(
        private BarOperationalRules $rules
    ) {}

    public function lockStation(
        Hotel $hotel,
        Outlet $outlet,
        int $stationId
    ): OutletPreparationStation {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'Bar station locking requires a transaction.'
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
        BarStationProfile $profile
    ): BarStationProfile {
        $station = $this->lockStation(
            $hotel,
            $outlet,
            $profile->preparation_station_id
        );

        return BarStationProfile::query()
            ->where('preparation_station_id', $station->id)
            ->lockForUpdate()
            ->findOrFail($profile->id);
    }

    public function validateSettings(
        array $data
    ): array {
        $data = Validator::make($data, [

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
                'max:120',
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

            'hotel_id' => ['prohibited'],

            'outlet_id' => ['prohibited'],

        ])->validate();

        if (
            array_key_exists('acceptance_required', $data) &&
            ! filter_var(
                $data['acceptance_required'],
                FILTER_VALIDATE_BOOLEAN
            )
        ) {
            throw ValidationException::withMessages([
                'acceptance_required' => 'Automatic acceptance is not yet supported.',
            ]);
        }

        return array_intersect_key(
            $data,
            array_flip([
                'maximum_concurrent_tickets',
                'default_preparation_minutes',
                'acceptance_required',
                'estimate_required',
                'automatic_priority_enabled',
            ])
        );
    }

    public function create(
        Hotel $hotel,
        Outlet $outlet,
        OutletPreparationStation $station,
        User $actor,
        array $data = []
    ): BarStationProfile {
        $data = $this->validateSettings($data);

        return DB::transaction(function () use (
            $hotel, $outlet, $station, $actor, $data
        ) {
            $station = $this->lockStation(
                $hotel,
                $outlet,
                $station->id
            );

            $actor = $actor->fresh();

            abort_unless(
                $actor && $actor->isActive(),
                403
            );

            Gate::forUser($actor)->authorize(
                'bar.profiles.create',
                [$hotel, $outlet]
            );

            abort_unless(
                $outlet->fresh()?->isActive(),
                422,
                'Outlet must be active.'
            );

            if (
                $station->status !== 'active' ||
                ! $this->rules->supportsStationType(
                    (string) $station->type
                )
            ) {
                throw ValidationException::withMessages([
                    'station' => 'Station is not an eligible bar station.',
                ]);
            }

            if (
                BarStationProfile::query()
                    ->where(
                        'preparation_station_id',
                        $station->id
                    )->exists()
            ) {
                throw ValidationException::withMessages([
                    'station' => 'Bar profile already exists.',
                ]);
            }

            $profile = new BarStationProfile;

            $profile->forceFill([
                ...config('bar.defaults'),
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
        BarStationProfile $profile,
        User $actor,
        array $data
    ): BarStationProfile {
        $data = $this->validateSettings($data);

        return DB::transaction(function () use (
            $hotel, $outlet, $profile, $actor, $data
        ) {
            $profile = $this->lockProfile(
                $hotel,
                $outlet,
                $profile
            );

            $actor = $actor->fresh();

            abort_unless(
                $actor && $actor->isActive(),
                403
            );

            Gate::forUser($actor)->authorize(
                'bar.profiles.update',
                [$hotel, $outlet]
            );

            if (
                isset($data['maximum_concurrent_tickets']) &&
                $data['maximum_concurrent_tickets'] <
                    $profile->maximum_concurrent_tickets
            ) {
                $contract = BarWorkloadVerifier::class;

                if (! app()->bound($contract)) {
                    throw ValidationException::withMessages([
                        'capacity' => 'Bar workload cannot yet be verified.',
                    ]);
                }

                $count = app($contract)
                    ->activeTicketCount($profile);

                if (
                    $count < 0 ||
                    $data['maximum_concurrent_tickets'] < $count
                ) {
                    throw ValidationException::withMessages([
                        'capacity' => 'Capacity cannot be below active workload.',
                    ]);
                }
            }

            $profile->forceFill([
                ...$data,
                'updated_by' => $actor->id,
            ])->save();

            return $profile->fresh();
        });
    }
}
