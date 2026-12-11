<?php

namespace App\Modules\Outlet\Services;

use App\Models\Hotel;
use App\Models\Outlet;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OutletScheduleService
{
    public function __construct(
        private OperatingHoursService $hours,
        private OutletLifecycleService $lifecycle
    ) {}

    public function replace(
        Hotel $hotel,
        Outlet $outlet,
        array $schedule
    ): Collection {
        $schedule = $this->hours->validateSchedule(
            $schedule
        );

        return DB::transaction(function () use (
            $hotel, $outlet, $schedule
        ) {
            $outlet = $this->lifecycle->lockOutlet(
                $hotel,
                $outlet
            );

            foreach ($schedule as $day) {
                $outlet->operatingHours()->updateOrCreate(
                    ['day_of_week' => $day['day_of_week']],
                    $day
                );
            }

            return $outlet->operatingHours()
                ->orderBy('day_of_week')
                ->get();
        });
    }

    public function isOperational(
        Outlet $outlet,
        CarbonInterface $localTime
    ): bool {
        if (
            ! $outlet->isActive() ||
            $outlet->operational_status !== 'open'
        ) {
            return false;
        }

        if (
            $outlet->department_id &&
            ! $outlet->department()->active()->exists()
        ) {
            return false;
        }

        $schedule = $outlet->operatingHours()
            ->get()
            ->toArray();

        return $this->hours->isOpen(
            $schedule,
            $localTime
        );
    }
}
