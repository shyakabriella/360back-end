<?php

namespace Tests\Feature\Bar;

use App\Models\BarStaffAssignment;
use App\Models\BarStationProfile;
use App\Modules\Bar\Services\BarOperationalRules;
use App\Modules\Bar\Services\BarProfileService;
use App\Modules\Bar\Services\BarTimingService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BarRulesTest extends TestCase
{
    private function rules(): BarOperationalRules
    {
        return app(BarOperationalRules::class);
    }

    private function timing(): BarTimingService
    {
        return app(BarTimingService::class);
    }

    private function profile(
        string $operation = 'open',
        string $status = 'active',
        int $capacity = 15
    ): BarStationProfile {
        $profile = new BarStationProfile;

        $profile->forceFill([
            'status' => $status,
            'operational_status' => $operation,
            'maximum_concurrent_tickets' => $capacity,
        ]);

        return $profile;
    }

    public function test_four_station_types_exist(): void
    {
        $this->assertCount(
            4,
            config('bar.supported_station_types')
        );
    }

    public function test_twenty_four_permissions_exist(): void
    {
        $this->assertCount(
            24,
            config('bar_permissions')
        );
    }

    public function test_bar_station_is_supported(): void
    {
        $this->assertTrue(
            $this->rules()->supportsStationType('bar')
        );
    }

    public function test_coffee_station_is_supported(): void
    {
        $this->assertTrue(
            $this->rules()->supportsStationType('coffee')
        );
    }

    public function test_juice_station_is_supported(): void
    {
        $this->assertTrue(
            $this->rules()->supportsStationType('juice')
        );
    }

    public function test_cocktail_station_is_supported(): void
    {
        $this->assertTrue(
            $this->rules()->supportsStationType('cocktail')
        );
    }

    public function test_kitchen_station_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->supportsStationType('kitchen')
        );
    }

    public function test_unknown_station_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->supportsStationType('unknown')
        );
    }

    public function test_closed_bar_can_open(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'closed', 'open'
            )
        );
    }

    public function test_open_bar_can_become_busy(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'open', 'busy'
            )
        );
    }

    public function test_open_bar_can_pause(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'open', 'paused'
            )
        );
    }

    public function test_closed_bar_cannot_become_busy(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'closed', 'busy'
            )
        );
    }

    public function test_busy_bar_cannot_close_directly(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'busy', 'closed'
            )
        );
    }

    public function test_unknown_operation_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'open', 'unknown'
            )
        );
    }

    public function test_invalid_transition_throws_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->rules()->ensureTransition(
            'closed', 'busy'
        );
    }

    public function test_open_bar_accepts_new_ticket(): void
    {
        $this->assertTrue(
            $this->profile()->canAcceptTicket(5)
        );
    }

    public function test_full_bar_cannot_accept_new_ticket(): void
    {
        $this->assertFalse(
            $this->profile()->canAcceptTicket(15)
        );
    }

    public function test_negative_workload_is_rejected(): void
    {
        $this->assertFalse(
            $this->profile()->canAcceptTicket(-1)
        );
    }

    public function test_inactive_bar_cannot_accept_ticket(): void
    {
        $this->assertFalse(
            $this->profile('open', 'inactive')
                ->canAcceptTicket(0)
        );
    }

    public function test_closed_bar_cannot_accept_ticket(): void
    {
        $this->assertFalse(
            $this->profile('closed')
                ->canAcceptTicket(0)
        );
    }

    public function test_busy_bar_cannot_accept_ticket(): void
    {
        $this->assertFalse(
            $this->profile('busy')
                ->canAcceptTicket(0)
        );
    }

    public function test_busy_bar_can_continue_preparation(): void
    {
        $this->assertTrue(
            $this->profile('busy')
                ->canContinuePreparation()
        );
    }

    public function test_paused_bar_can_finish_preparation(): void
    {
        $this->assertTrue(
            $this->profile('paused')
                ->canContinuePreparation()
        );
    }

    public function test_closed_bar_cannot_prepare(): void
    {
        $this->assertFalse(
            $this->profile('closed')
                ->canContinuePreparation()
        );
    }

    public function test_unresolved_tickets_prevent_closure(): void
    {
        $this->assertFalse(
            $this->rules()->canClose(2)
        );
    }

    public function test_empty_bar_can_close(): void
    {
        $this->assertTrue(
            $this->rules()->canClose(0)
        );
    }

    public function test_negative_workload_cannot_authorize_closure(): void
    {
        $this->assertFalse(
            $this->rules()->canClose(-1)
        );
    }

    public function test_remaining_capacity_is_calculated(): void
    {
        $this->assertSame(
            6,
            $this->rules()->remainingCapacity(
                $this->profile(), 9
            )
        );
    }

    public function test_unavailable_bar_has_zero_capacity(): void
    {
        $this->assertSame(
            0,
            $this->rules()->remainingCapacity(
                $this->profile('paused'), 3
            )
        );
    }

    public function test_valid_preparation_duration(): void
    {
        $this->assertTrue(
            $this->rules()->validPreparationMinutes(10)
        );
    }

    public function test_zero_duration_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->validPreparationMinutes(0)
        );
    }

    public function test_excessive_duration_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->validPreparationMinutes(121)
        );
    }

    public function test_estimated_ready_time(): void
    {
        $start = CarbonImmutable::parse(
            '2026-12-11 12:30:00',
            'Africa/Kigali'
        );

        $ready = $this->timing()
            ->estimatedReadyAt($start, 10);

        $this->assertSame(
            '12:40:00',
            $ready->format('H:i:s')
        );
    }

    public function test_original_timestamp_is_preserved(): void
    {
        $start = CarbonImmutable::parse(
            '2026-12-11 12:30:00'
        );

        $this->timing()->estimatedReadyAt(
            $start, 10
        );

        $this->assertSame(
            '12:30:00',
            $start->format('H:i:s')
        );
    }

    public function test_invalid_estimate_throws_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->timing()->estimatedReadyAt(
            CarbonImmutable::now(),
            0
        );
    }

    public function test_delay_is_detected(): void
    {
        $estimate = CarbonImmutable::now();

        $this->assertTrue(
            $this->timing()->isDelayed(
                $estimate,
                $estimate->addMinutes(3)
            )
        );
    }

    public function test_ready_beverage_is_not_currently_delayed(): void
    {
        $estimate = CarbonImmutable::now();

        $this->assertFalse(
            $this->timing()->isDelayed(
                $estimate,
                $estimate->addMinutes(3),
                true
            )
        );
    }

    public function test_delay_seconds(): void
    {
        $estimate = CarbonImmutable::now();

        $this->assertSame(
            180,
            $this->timing()->delaySeconds(
                $estimate,
                $estimate->addMinutes(3)
            )
        );
    }

    public function test_elapsed_seconds(): void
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

    public function test_supported_staff_roles(): void
    {
        foreach ([
            'bar_manager',
            'bartender',
            'barista',
            'bar_assistant',
        ] as $role) {
            $this->assertTrue(
                $this->rules()->validStaffRole($role)
            );
        }
    }

    public function test_waiter_is_not_bar_preparation_role(): void
    {
        $this->assertFalse(
            $this->rules()->validStaffRole('waiter')
        );
    }

    public function test_bartender_can_prepare_beverages(): void
    {
        $assignment = new BarStaffAssignment;

        $assignment->forceFill([
            'status' => 'active',
            'assignment_role' => 'bartender',
        ]);

        $this->assertTrue(
            $assignment->canPrepareBeverages()
        );
    }

    public function test_assistant_cannot_independently_prepare(): void
    {
        $assignment = new BarStaffAssignment;

        $assignment->forceFill([
            'status' => 'active',
            'assignment_role' => 'bar_assistant',
        ]);

        $this->assertFalse(
            $assignment->canPrepareBeverages()
        );
    }

    public function test_ended_assignment_is_inactive(): void
    {
        $assignment = new BarStaffAssignment;

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ]);

        $this->assertFalse(
            $assignment->isActive()
        );
    }

    public function test_profile_uses_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new BarStationProfile)->getRouteKeyName()
        );
    }

    public function test_staff_uses_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new BarStaffAssignment)->getRouteKeyName()
        );
    }

    public function test_profile_ownership_is_guarded(): void
    {
        $this->assertFalse(
            (new BarStationProfile)
                ->isFillable('preparation_station_id')
        );
    }

    public function test_assignment_active_slot_is_hidden(): void
    {
        $assignment = new BarStaffAssignment;

        $assignment->active_slot = 1;

        $this->assertArrayNotHasKey(
            'active_slot',
            $assignment->toArray()
        );
    }

    public function test_valid_profile_settings(): void
    {
        $data = app(BarProfileService::class)
            ->validateSettings([
                'maximum_concurrent_tickets' => 20,
                'default_preparation_minutes' => 15,
            ]);

        $this->assertSame(
            20,
            $data['maximum_concurrent_tickets']
        );
    }

    public function test_profile_settings_cannot_change_ownership(): void
    {
        $this->expectException(ValidationException::class);

        app(BarProfileService::class)
            ->validateSettings([
                'preparation_station_id' => 999,
            ]);
    }

    public function test_profile_settings_cannot_change_status(): void
    {
        $this->expectException(ValidationException::class);

        app(BarProfileService::class)
            ->validateSettings([
                'operational_status' => 'open',
            ]);
    }

    public function test_unsupported_automatic_acceptance_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        app(BarProfileService::class)
            ->validateSettings([
                'acceptance_required' => false,
            ]);
    }

    public function test_unknown_configuration_fields_are_discarded(): void
    {
        $data = app(BarProfileService::class)
            ->validateSettings([
                'maximum_concurrent_tickets' => 20,
                'created_by' => 999,
            ]);

        $this->assertArrayNotHasKey(
            'created_by',
            $data
        );
    }
}
