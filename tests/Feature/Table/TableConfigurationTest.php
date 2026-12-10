<?php

namespace Tests\Feature\Table;

use App\Models\OutletTable;
use App\Modules\Table\Services\BulkTableService;
use App\Modules\Table\Services\TableLayoutService;
use App\Modules\Table\Services\TableLifecycleService;
use App\Modules\Table\Services\TableService;
use App\Modules\Table\Services\TableStatusRules;
use App\Modules\Table\Services\TableStatusService;
use Tests\TestCase;

class TableConfigurationTest extends TestCase
{
    public function test_five_table_shapes_exist(): void
    {
        $this->assertCount(5, config('outlet_tables.shapes'));
    }

    public function test_maximum_table_capacity(): void
    {
        $this->assertSame(
            100, config('outlet_tables.maximum_capacity')
        );
    }

    public function test_maximum_bulk_creation(): void
    {
        $this->assertSame(
            100, config('outlet_tables.maximum_bulk_creation')
        );
    }

    public function test_table_route_key_is_public_id(): void
    {
        $this->assertSame(
            'public_id', (new OutletTable)->getRouteKeyName()
        );
    }

    public function test_tenant_fields_are_not_mass_assignable(): void
    {
        $table = new OutletTable;

        $this->assertFalse($table->isFillable('hotel_id'));
        $this->assertFalse($table->isFillable('outlet_id'));
        $this->assertFalse($table->isFillable('public_id'));
        $this->assertFalse($table->isFillable('service_area_id'));
    }

    public function test_status_cannot_be_mass_assigned(): void
    {
        $table = new OutletTable;

        $this->assertFalse($table->isFillable('status'));
        $this->assertFalse($table->isFillable('service_status'));
    }

    public function test_cleaning_table_cannot_be_deactivated(): void
    {
        $this->assertFalse(
            app(TableStatusRules::class)->canDeactivate('cleaning')
        );
    }

    public function test_out_of_service_table_can_be_deactivated(): void
    {
        $this->assertTrue(
            app(TableStatusRules::class)->canDeactivate('out_of_service')
        );
    }

    public function test_reserved_table_can_return_to_available(): void
    {
        $this->assertTrue(
            app(TableStatusRules::class)->canTransition(
                'reserved', 'available'
            )
        );
    }

    public function test_services_can_be_resolved(): void
    {
        foreach ([
            TableService::class,
            BulkTableService::class,
            TableLifecycleService::class,
            TableStatusService::class,
            TableLayoutService::class,
        ] as $service) {
            $this->assertInstanceOf($service, app($service));
        }
    }

    public function test_reserved_table_is_not_available(): void
    {
        $table = new OutletTable;

        $table->status = 'active';
        $table->service_status = 'reserved';

        $this->assertFalse($table->isAvailable());
    }

    public function test_layout_permissions_exist(): void
    {
        $this->assertArrayHasKey(
            'tables.layout.update',
            config('table_permissions')
        );
    }
}
