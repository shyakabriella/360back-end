<?php

namespace Tests\Feature\WaiterAssignment;

use App\Models\WaiterProfile;
use App\Models\WaiterTableAssignment;
use App\Modules\WaiterAssignment\Services\WaiterAvailabilityRules;
use App\Modules\WaiterAssignment\Services\WaiterWorkloadService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WaiterAssignmentRulesTest extends TestCase
{
    private function profile(
        int $id = 1,
        int $capacity = 5,
        string $availability = 'available'
    ): WaiterProfile {
        $profile = new WaiterProfile;

        $profile->forceFill([
            'id' => $id,
            'hotel_id' => 1,
            'outlet_id' => 1,
            'user_id' => $id,
            'status' => 'active',
            'availability_status' => $availability,
            'maximum_tables' => $capacity,
            'automatic_assignment_enabled' => true,
        ]);

        return $profile;
    }

    private function availabilityRules(): WaiterAvailabilityRules
    {
        return app(WaiterAvailabilityRules::class);
    }

    private function workloadService(): WaiterWorkloadService
    {
        return app(WaiterWorkloadService::class);
    }

    public function test_four_availability_statuses_exist(): void
    {
        $this->assertCount(
            4,
            config('waiter_assignment.availability_statuses')
        );
    }

    public function test_twenty_two_permissions_exist(): void
    {
        $this->assertCount(
            22,
            config('waiter_assignment_permissions')
        );
    }

    public function test_available_waiter_can_receive_table(): void
    {
        $this->assertTrue(
            $this->profile()->canReceiveNewTable(2)
        );
    }

    public function test_waiter_at_capacity_is_rejected(): void
    {
        $this->assertFalse(
            $this->profile()->canReceiveNewTable(5)
        );
    }

    public function test_waiter_above_capacity_is_rejected(): void
    {
        $this->assertFalse(
            $this->profile()->canReceiveNewTable(6)
        );
    }

    public function test_negative_workload_is_rejected(): void
    {
        $this->assertFalse(
            $this->profile()->canReceiveNewTable(-1)
        );
    }

    public function test_busy_waiter_cannot_receive_new_table(): void
    {
        $this->assertFalse(
            $this->profile(1, 5, 'busy')
                ->canReceiveNewTable(1)
        );
    }

    public function test_busy_waiter_can_serve_existing_tables(): void
    {
        $this->assertTrue(
            $this->availabilityRules()
                ->canServeExistingAssignment(
                    $this->profile(1, 5, 'busy')
                )
        );
    }

    public function test_waiter_on_break_cannot_receive_table(): void
    {
        $this->assertFalse(
            $this->profile(1, 5, 'on_break')
                ->canReceiveNewTable(0)
        );
    }

    public function test_off_duty_waiter_is_unavailable(): void
    {
        $this->assertFalse(
            $this->profile(1, 5, 'off_duty')
                ->isAvailable()
        );
    }

    public function test_inactive_waiter_is_unavailable(): void
    {
        $profile = $this->profile();

        $profile->status = 'inactive';

        $this->assertFalse(
            $profile->isAvailable()
        );
    }

    public function test_off_duty_waiter_can_become_available(): void
    {
        $this->assertTrue(
            $this->availabilityRules()->canTransition(
                'off_duty', 'available'
            )
        );
    }

    public function test_available_waiter_can_take_break(): void
    {
        $this->assertTrue(
            $this->availabilityRules()->canTransition(
                'available', 'on_break'
            )
        );
    }

    public function test_busy_waiter_cannot_directly_go_off_duty(): void
    {
        $this->assertFalse(
            $this->availabilityRules()->canTransition(
                'busy', 'off_duty'
            )
        );
    }

    public function test_invalid_availability_is_rejected(): void
    {
        $this->assertFalse(
            $this->availabilityRules()->canTransition(
                'available', 'unknown'
            )
        );
    }

    public function test_invalid_transition_throws_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->availabilityRules()->ensureTransition(
            'busy', 'off_duty'
        );
    }

    public function test_break_requires_coverage_check(): void
    {
        $this->assertTrue(
            $this->availabilityRules()
                ->requiresCoverageCheck('on_break')
        );
    }

    public function test_off_duty_requires_coverage_check(): void
    {
        $this->assertTrue(
            $this->availabilityRules()
                ->requiresCoverageCheck('off_duty')
        );
    }

    public function test_automatic_assignment_can_be_disabled(): void
    {
        $profile = $this->profile();

        $profile->automatic_assignment_enabled = false;

        $this->assertFalse(
            $this->availabilityRules()
                ->canReceiveAssignment($profile, 1, true)
        );
    }

    public function test_manual_assignment_remains_available(): void
    {
        $profile = $this->profile();

        $profile->automatic_assignment_enabled = false;

        $this->assertTrue(
            $this->availabilityRules()
                ->canReceiveAssignment($profile, 1, false)
        );
    }

    public function test_lowest_workload_ratio_is_selected(): void
    {
        $selected = $this->workloadService()->select(
            collect([
                $this->profile(1, 5),
                $this->profile(2, 10),
                $this->profile(3, 3),
            ]),
            [
                1 => 2,
                2 => 4,
                3 => 1,
            ]
        );

        $this->assertSame(3, $selected->id);
    }

    public function test_full_waiter_is_excluded(): void
    {
        $selected = $this->workloadService()->select(
            collect([
                $this->profile(1, 5),
                $this->profile(2, 5),
            ]),
            [
                1 => 5,
                2 => 2,
            ]
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_unavailable_waiter_is_excluded(): void
    {
        $selected = $this->workloadService()->select(
            collect([
                $this->profile(1, 5, 'on_break'),
                $this->profile(2, 5),
            ]),
            [
                1 => 0,
                2 => 3,
            ]
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_no_available_candidate_returns_null(): void
    {
        $selected = $this->workloadService()->select(
            collect([
                $this->profile(1, 5, 'off_duty'),
            ]),
            [
                1 => 0,
            ]
        );

        $this->assertNull($selected);
    }

    public function test_missing_workload_is_not_assumed_zero(): void
    {
        $selected = $this->workloadService()->select(
            collect([$this->profile()]),
            []
        );

        $this->assertNull($selected);
    }

    public function test_equal_ratios_prefer_fewer_tables(): void
    {
        $selected = $this->workloadService()->select(
            collect([
                $this->profile(1, 10),
                $this->profile(2, 5),
            ]),
            [
                1 => 4,
                2 => 2,
            ]
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_equal_workload_prefers_longest_waiting_waiter(): void
    {
        $first = $this->profile(1);

        $first->last_assigned_at = now()->subMinute();

        $second = $this->profile(2);

        $second->last_assigned_at = now()->subMinutes(10);

        $selected = $this->workloadService()->select(
            collect([$first, $second]),
            [
                1 => 1,
                2 => 1,
            ]
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_remaining_capacity_is_calculated(): void
    {
        $this->assertSame(
            3,
            $this->workloadService()
                ->remainingCapacity(
                    $this->profile(1, 5), 2
                )
        );
    }

    public function test_unavailable_waiter_has_no_new_capacity(): void
    {
        $this->assertSame(
            0,
            $this->workloadService()
                ->remainingCapacity(
                    $this->profile(1, 5, 'busy'), 1
                )
        );
    }

    public function test_profile_uses_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new WaiterProfile)->getRouteKeyName()
        );
    }

    public function test_assignment_uses_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new WaiterTableAssignment)->getRouteKeyName()
        );
    }

    public function test_waiter_ownership_fields_are_guarded(): void
    {
        $profile = new WaiterProfile;

        foreach ([
            'hotel_id',
            'outlet_id',
            'user_id',
            'status',
            'maximum_tables',
        ] as $field) {
            $this->assertFalse(
                $profile->isFillable($field)
            );
        }
    }

    public function test_assignment_active_slot_is_hidden(): void
    {
        $assignment = new WaiterTableAssignment;

        $assignment->active_slot = 1;

        $this->assertArrayNotHasKey(
            'active_slot',
            $assignment->toArray()
        );
    }

    public function test_ended_assignment_is_not_active(): void
    {
        $assignment = new WaiterTableAssignment;

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ]);

        $this->assertFalse(
            $assignment->isActive()
        );
    }
}
