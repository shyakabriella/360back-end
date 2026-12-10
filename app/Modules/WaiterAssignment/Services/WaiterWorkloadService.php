<?php

namespace App\Modules\WaiterAssignment\Services;

use App\Models\WaiterProfile;
use Illuminate\Support\Collection;

class WaiterWorkloadService
{
    public function __construct(
        private WaiterAvailabilityRules $availability
    ) {}

    public function select(
        Collection $profiles,
        array $assignmentCounts
    ): ?WaiterProfile {
        return $profiles
            ->filter(function ($profile) use (
                $assignmentCounts
            ) {
                if (
                    ! $profile instanceof WaiterProfile ||
                    $profile->id === null ||
                    ! array_key_exists(
                        $profile->id,
                        $assignmentCounts
                    )
                ) {
                    return false;
                }

                $count = $assignmentCounts[$profile->id];

                return is_int($count)
                    && $this->availability
                        ->canReceiveAssignment(
                            $profile,
                            $count,
                            true
                        );
            })
            ->sort(function (
                WaiterProfile $first,
                WaiterProfile $second
            ) use ($assignmentCounts) {
                $firstCount =
                    $assignmentCounts[$first->id];

                $secondCount =
                    $assignmentCounts[$second->id];

                // Compare ratios without floating-point arithmetic.
                $ratioComparison =
                    ($firstCount * $second->maximum_tables)
                    <=>
                    ($secondCount * $first->maximum_tables);

                if ($ratioComparison !== 0) {
                    return $ratioComparison;
                }

                $countComparison =
                    $firstCount <=> $secondCount;

                if ($countComparison !== 0) {
                    return $countComparison;
                }

                $timeComparison =
                    ($first->last_assigned_at?->timestamp ?? PHP_INT_MIN)
                    <=>
                    ($second->last_assigned_at?->timestamp ?? PHP_INT_MIN);

                if ($timeComparison !== 0) {
                    return $timeComparison;
                }

                return $first->id <=> $second->id;
            })
            ->first();
    }

    public function remainingCapacity(
        WaiterProfile $profile,
        int $assignedTables
    ): int {
        if (
            ! $profile->isAvailable() ||
            $assignedTables < 0
        ) {
            return 0;
        }

        return max(
            0,
            $profile->maximum_tables - $assignedTables
        );
    }
}
