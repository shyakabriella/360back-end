<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\OutletPreparationStation;
use App\Models\User;
use App\Modules\Bar\Contracts\BarWorkloadVerifier;
use App\Modules\Settings\Services\HotelSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;

class BarProfileService
{
    public function __construct(
        private BarOperationalRules $rules,
        private ?HotelSettingsService $settings = null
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

    public function lockTicket(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket
    ): array {
        $profile = $this->lockProfile(
            $hotel, $outlet, $profile
        );

        $ticket = $profile->tickets()
            ->lockForUpdate()
            ->findOrFail($ticket->id);

        return [$profile, $ticket];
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
                ! array_key_exists($station->type, config('outlets.station_types', [])) ||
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

            $hotelDefaults = $this->settings?->category($hotel, 'bar') ?? [];
            $effective = $this->validateSettings(array_replace(
                config('bar.defaults'),
                array_filter([
                    'default_preparation_minutes' => $hotelDefaults['default_preparation_minutes'] ?? null,
                    'acceptance_required' => $hotelDefaults['acceptance_required'] ?? null,
                    'estimate_required' => $hotelDefaults['preparation_eta_required'] ?? null,
                ], fn ($value): bool => $value !== null),
                $data,
            ));

            $profile = new BarStationProfile;

            $profile->forceFill([
                ...$effective,

                'preparation_station_id' => $station->id,

                'status' => 'active',

                'operational_status' => 'closed',

                'operational_status_changed_at' => now(),

                'created_by' => $actor->id,

                'updated_by' => $actor->id,
            ])->save();

            BarAudit::operation($profile, 'profile_created', $actor, $profile->public_id, null, $effective);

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
                $count = $profile->tickets()->activePreparation()->count();

                if (
                    $count < 0 ||
                    $data['maximum_concurrent_tickets'] < $count
                ) {
                    throw ValidationException::withMessages([
                        'capacity' => 'Capacity cannot be below active workload.',
                    ]);
                }
            }

            $previous = $profile->only(array_keys($data));
            $profile->forceFill($data);
            if ($profile->isDirty()) {
                $profile->forceFill(['updated_by' => $actor->id])->save();
                BarAudit::operation($profile, 'profile_configured', $actor, $profile->public_id, $previous, $profile->only(array_keys($data)));
            }

            return $profile->fresh();
        });
    }

    public function setActive(Hotel $hotel, Outlet $outlet, BarStationProfile $profile, User $actor, bool $active): BarStationProfile
    {
        return DB::transaction(function () use ($hotel, $outlet, $profile, $actor, $active): BarStationProfile {
            $profile = $this->lockProfile($hotel, $outlet, $profile);
            $actor = $actor->fresh();
            abort_unless($actor?->isActive(), 403);
            $operation = $active ? 'activate' : 'deactivate';
            Gate::forUser($actor)->authorize('bar.profiles.'.$operation, [$hotel, $outlet]);
            if ($profile->isActive() === $active) {
                return $profile;
            }

            if ($active) {
                $station = $profile->preparationStation;
                abort_unless($outlet->fresh()?->isActive() && $station->status === 'active'
                    && array_key_exists($station->type, config('outlets.station_types', []))
                    && $this->rules->supportsStationType($station->type), 422);
            } else {
                abort_unless($profile->operational_status === 'closed', 422, 'Close the bar before deactivation.');
                $workload = app()->bound(BarWorkloadVerifier::class) ? app(BarWorkloadVerifier::class) : app(BarTicketWorkloadVerifier::class);
                abort_unless($workload->unresolvedTicketCount($profile) === 0, 422, 'Resolve outstanding beverage obligations first.');
            }

            $previous = $profile->status;
            $profile->forceFill(['status' => $active ? 'active' : 'inactive', 'updated_by' => $actor->id])->save();
            BarAudit::operation($profile, $active ? 'profile_activated' : 'profile_deactivated', $actor, $profile->public_id,
                ['status' => $previous], ['status' => $profile->status]);

            return $profile;
        });
    }
}
