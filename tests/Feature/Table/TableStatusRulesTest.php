<?php

namespace Tests\Feature\Table;

use App\Models\OutletTable;
use App\Modules\Table\Services\TableStatusRules;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TableStatusRulesTest extends TestCase
{
    private function rules(): TableStatusRules
    {
        return app(TableStatusRules::class);
    }

    public function test_five_service_statuses_exist(): void
    {
        $this->assertCount(
            5,
            config('outlet_tables.service_statuses')
        );
    }

    public function test_ten_permissions_exist(): void
    {
        $this->assertCount(
            10,
            config('table_permissions')
        );
    }

    public function test_available_table_can_be_occupied(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'available',
                'occupied'
            )
        );
    }

    public function test_available_table_can_be_reserved(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'available',
                'reserved'
            )
        );
    }

    public function test_reserved_table_can_be_occupied(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'reserved',
                'occupied'
            )
        );
    }

    public function test_occupied_table_requires_cleaning(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'occupied',
                'cleaning'
            )
        );
    }

    public function test_occupied_table_cannot_skip_cleaning(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'occupied',
                'available'
            )
        );
    }

    public function test_cleaned_table_becomes_available(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'cleaning',
                'available'
            )
        );
    }

    public function test_out_of_service_table_cannot_be_occupied(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'out_of_service',
                'occupied'
            )
        );
    }

    public function test_occupied_table_cannot_be_deactivated(): void
    {
        $this->assertFalse(
            $this->rules()->canDeactivate('occupied')
        );
    }

    public function test_reserved_table_cannot_be_deactivated(): void
    {
        $this->assertFalse(
            $this->rules()->canDeactivate('reserved')
        );
    }

    public function test_available_table_can_be_deactivated(): void
    {
        $this->assertTrue(
            $this->rules()->canDeactivate('available')
        );
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition(
                'available',
                'invalid'
            )
        );
    }

    public function test_invalid_transition_throws_exception(): void
    {
        $this->expectException(
            ValidationException::class
        );

        $this->rules()->ensureTransition(
            'occupied',
            'reserved'
        );
    }

    public function test_inactive_table_is_unavailable(): void
    {
        $table = new OutletTable;

        $table->status = 'inactive';
        $table->service_status = 'available';

        $this->assertFalse($table->isAvailable());
    }

    public function test_active_available_table_is_available(): void
    {
        $table = new OutletTable;

        $table->status = 'active';
        $table->service_status = 'available';

        $this->assertTrue($table->isAvailable());
    }

    public function test_active_occupied_table_is_unavailable(): void
    {
        $table = new OutletTable;

        $table->status = 'active';
        $table->service_status = 'occupied';

        $this->assertFalse($table->isAvailable());
    }
}
