<?php

namespace Tests\Feature\Outlet;

use App\Models\Outlet;
use App\Modules\Outlet\Services\OutletScheduleService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class OutletAvailabilityTest extends TestCase
{
    public function test_inactive_outlet_cannot_operate(): void
    {
        $outlet = new Outlet([
            'status' => 'inactive',
            'operational_status' => 'open',
        ]);

        $this->assertFalse(
            app(OutletScheduleService::class)->isOperational(
                $outlet,
                CarbonImmutable::parse(
                    '2026-12-10 13:00:00',
                    'Africa/Kigali'
                )
            )
        );
    }

    public function test_manually_closed_outlet_cannot_operate(): void
    {
        $outlet = new Outlet([
            'status' => 'active',
            'operational_status' => 'closed',
        ]);

        $this->assertFalse(
            app(OutletScheduleService::class)->isOperational(
                $outlet,
                CarbonImmutable::parse(
                    '2026-12-10 13:00:00',
                    'Africa/Kigali'
                )
            )
        );
    }

    public function test_temporarily_closed_outlet_cannot_operate(): void
    {
        $outlet = new Outlet([
            'status' => 'active',
            'operational_status' => 'temporarily_closed',
        ]);

        $this->assertFalse(
            app(OutletScheduleService::class)->isOperational(
                $outlet,
                CarbonImmutable::parse(
                    '2026-12-10 13:00:00',
                    'Africa/Kigali'
                )
            )
        );
    }

    public function test_outlet_manager_assignment_type_exists(): void
    {
        $this->assertContains(
            'manager',
            config('outlets.assignment_types')
        );
    }

    public function test_kitchen_and_bar_station_types_exist(): void
    {
        $types = config('outlets.station_types');

        $this->assertArrayHasKey('kitchen', $types);
        $this->assertArrayHasKey('bar', $types);
    }

    public function test_waiter_assignment_type_exists(): void
    {
        $this->assertContains(
            'waiter',
            config('outlets.assignment_types')
        );
    }
}
