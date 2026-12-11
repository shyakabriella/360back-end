<?php

namespace Tests\Feature\Kitchen;

use App\Models\KitchenStaffAssignment;
use App\Models\KitchenStationProfile;
use App\Modules\Kitchen\Services\KitchenOperationalRules;
use App\Modules\Kitchen\Services\KitchenProfileService;
use App\Modules\Kitchen\Services\KitchenTimingService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class KitchenRulesTest extends TestCase
{
    private function rules(): KitchenOperationalRules
    {
        return app(KitchenOperationalRules::class);
    }

    private function timing(): KitchenTimingService
    {
        return app(KitchenTimingService::class);
    }

    private function kitchen(
        string $operation = 'open',
        string $status = 'active',
        int $capacity = 10
    ): KitchenStationProfile {
        $profile = new KitchenStationProfile;

        $profile->forceFill([
            'id' => 1,
            'status' => $status,
            'operational_status' => $operation,
            'maximum_concurrent_tickets' => $capacity,
        ]);

        return $profile;
    }

    public function test_four_kitchen_station_types_exist(): void
    {
        $this->assertCount(
            4,
            config('kitchen.supported_station_types')
        );
    }

    public function test_twenty_four_permissions_exist(): void
    {
        $this->assertCount(
            24,
            config('kitchen_permissions')
        );
    }

    public function test_kitchen_station_is_supported(): void
    {
        $this->assertTrue(
            $this->rules()->supportsStationType('kitchen')
        );
    }

    public function test_grill_station_is_supported(): void
    {
        $this->assertTrue(
            $this->rules()->supportsStationType('grill')
        );
    }

    public function test_bar_station_is_not_kitchen(): void
    {
        $this->assertFalse(
            $this->rules()->supportsStationType('bar')
        );
    }

    public function test_unknown_station_type_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->supportsStationType('unknown')
        );
    }

    public function test_closed_kitchen_can_open(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'closed', 'open'
            )
        );
    }

    public function test_open_kitchen_can_become_busy(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'open', 'busy'
            )
        );
    }

    public function test_open_kitchen_can_pause(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'open', 'paused'
            )
        );
    }

    public function test_closed_kitchen_cannot_become_busy_directly(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'closed', 'busy'
            )
        );
    }

    public function test_busy_kitchen_cannot_close_directly(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'busy', 'closed'
            )
        );
    }

    public function test_unknown_operational_status_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'open', 'unknown'
            )
        );
    }

    public function test_invalid_transition_throws_exception(): void
    {
        $this->expectException(
            ValidationException::class
        );

        $this->rules()->ensureTransition(
            'closed', 'busy'
        );
    }

    public function test_open_kitchen_accepts_new_ticket(): void
    {
        $this->assertTrue(
            $this->kitchen()->canAcceptTicket(3)
        );
    }

    public function test_kitchen_at_capacity_rejects_new_preparation(): void
    {
        $this->assertFalse(
            $this->kitchen()->canAcceptTicket(10)
        );
    }

    public function test_negative_workload_is_rejected(): void
    {
        $this->assertFalse(
            $this->kitchen()->canAcceptTicket(-1)
        );
    }

    public function test_inactive_kitchen_cannot_accept_ticket(): void
    {
        $this->assertFalse(
            $this->kitchen('open', 'inactive')
                ->canAcceptTicket(0)
        );
    }

    public function test_closed_kitchen_cannot_accept_ticket(): void
    {
        $this->assertFalse(
            $this->kitchen('closed')->canAcceptTicket(0)
        );
    }

    public function test_busy_kitchen_cannot_accept_new_ticket(): void
    {
        $this->assertFalse(
            $this->kitchen('busy')->canAcceptTicket(0)
        );
    }

    public function test_busy_kitchen_can_continue_preparation(): void
    {
        $this->assertTrue(
            $this->kitchen('busy')
                ->canContinuePreparation()
        );
    }

    public function test_paused_kitchen_can_finish_existing_work(): void
    {
        $this->assertTrue(
            $this->kitchen('paused')
                ->canContinuePreparation()
        );
    }

    public function test_closed_kitchen_cannot_continue_preparation(): void
    {
        $this->assertFalse(
            $this->kitchen('closed')
                ->canContinuePreparation()
        );
    }

    public function test_unresolved_tickets_prevent_closure(): void
    {
        $this->assertFalse(
            $this->rules()->canClose(1)
        );
    }

    public function test_empty_kitchen_can_close(): void
    {
        $this->assertTrue(
            $this->rules()->canClose(0)
        );
    }

    public function test_remaining_capacity_is_calculated(): void
    {
        $this->assertSame(
            4,
            $this->rules()->remainingCapacity(
                $this->kitchen(), 6
            )
        );
    }

    public function test_unavailable_kitchen_has_zero_capacity(): void
    {
        $this->assertSame(
            0,
            $this->rules()->remainingCapacity(
                $this->kitchen('busy'), 3
            )
        );
    }

    public function test_valid_preparation_duration_is_accepted(): void
    {
        $this->assertTrue(
            $this->rules()->validPreparationMinutes(30)
        );
    }

    public function test_zero_preparation_duration_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->validPreparationMinutes(0)
        );
    }

    public function test_excessive_preparation_duration_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->validPreparationMinutes(481)
        );
    }

    public function test_estimated_ready_time_is_calculated(): void
    {
        $start = CarbonImmutable::parse(
            '2026-12-10 12:30:00',
            'Africa/Kigali'
        );

        $ready = $this->timing()
            ->estimatedReadyAt($start, 25);

        $this->assertSame(
            '12:55:00',
            $ready->format('H:i:s')
        );
    }

    public function test_estimate_does_not_modify_original_time(): void
    {
        $start = CarbonImmutable::parse(
            '2026-12-10 12:30:00'
        );

        $this->timing()->estimatedReadyAt($start, 30);

        $this->assertSame(
            '12:30:00',
            $start->format('H:i:s')
        );
    }

    public function test_invalid_estimate_throws_exception(): void
    {
        $this->expectException(
            ValidationException::class
        );

        $this->timing()->estimatedReadyAt(
            CarbonImmutable::now(),
            0
        );
    }

    public function test_delayed_preparation_is_detected(): void
    {
        $estimate = CarbonImmutable::now();

        $this->assertTrue(
            $this->timing()->isDelayed(
                $estimate,
                $estimate->addMinutes(5)
            )
        );
    }

    public function test_ready_food_is_not_currently_delayed(): void
    {
        $estimate = CarbonImmutable::now();

        $this->assertFalse(
            $this->timing()->isDelayed(
                $estimate,
                $estimate->addMinutes(5),
                true
            )
        );
    }

    public function test_delay_seconds_are_calculated(): void
    {
        $estimate = CarbonImmutable::now();

        $this->assertSame(
            300,
            $this->timing()->delaySeconds(
                $estimate,
                $estimate->addMinutes(5)
            )
        );
    }

    public function test_elapsed_seconds_are_calculated(): void
    {
        $start = CarbonImmutable::now();

        $this->assertSame(
            120,
            $this->timing()->elapsedSeconds(
                $start,
                $start->addMinutes(2)
            )
        );
    }

    public function test_reversed_timestamps_are_rejected(): void
    {
        $start = CarbonImmutable::now();

        $this->assertNull(
            $this->timing()->elapsedSeconds(
                $start,
                $start->subMinute()
            )
        );
    }

    public function test_three_kitchen_roles_are_supported(): void
    {
        foreach ([
            'head_chef',
            'chef',
            'kitchen_assistant',
        ] as $role) {
            $this->assertTrue(
                $this->rules()->validStaffRole($role)
            );
        }
    }

    public function test_waiter_is_not_kitchen_staff_role(): void
    {
        $this->assertFalse(
            $this->rules()->validStaffRole('waiter')
        );
    }

    public function test_kitchen_profile_uses_public_route_identifier(): void
    {
        $this->assertSame(
            'public_id',
            (new KitchenStationProfile)->getRouteKeyName()
        );
    }

    public function test_staff_assignment_uses_public_route_identifier(): void
    {
        $this->assertSame(
            'public_id',
            (new KitchenStaffAssignment)->getRouteKeyName()
        );
    }

    public function test_profile_ownership_is_guarded(): void
    {
        $profile = new KitchenStationProfile;

        $this->assertFalse(
            $profile->isFillable('preparation_station_id')
        );

        $this->assertFalse(
            $profile->isFillable('operational_status')
        );
    }

    public function test_staff_assignment_active_slot_is_hidden(): void
    {
        $assignment = new KitchenStaffAssignment;

        $assignment->active_slot = 1;

        $this->assertArrayNotHasKey(
            'active_slot',
            $assignment->toArray()
        );
    }

    public function test_ended_staff_assignment_is_not_active(): void
    {
        $assignment = new KitchenStaffAssignment;

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ]);

        $this->assertFalse($assignment->isActive());
    }

    public function test_profile_settings_can_be_validated(): void
    {
        $data = app(KitchenProfileService::class)
            ->validateSettings([
                'maximum_concurrent_tickets' => 20,
                'default_preparation_minutes' => 45,
            ]);

        $this->assertSame(
            20,
            $data['maximum_concurrent_tickets']
        );
    }

    public function test_profile_settings_cannot_change_ownership(): void
    {
        $this->expectException(
            ValidationException::class
        );

        app(KitchenProfileService::class)
            ->validateSettings([
                'preparation_station_id' => 999,
            ]);
    }

    public function test_profile_settings_cannot_change_operational_status(): void
    {
        $this->expectException(
            ValidationException::class
        );

        app(KitchenProfileService::class)
            ->validateSettings([
                'operational_status' => 'open',
            ]);
    }
}
