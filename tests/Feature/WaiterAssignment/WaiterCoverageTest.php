<?php

namespace Tests\Feature\WaiterAssignment;

use App\Models\WaiterAssignmentHistory;
use App\Models\WaiterProfile;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Modules\WaiterAssignment\Services\WaiterCoverageRules;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class WaiterCoverageTest extends TestCase
{
    private function waiter(
        int $id,
        string $availability = 'available',
        int $hotel = 1,
        int $outlet = 1
    ): WaiterProfile {
        $profile = new WaiterProfile;

        $profile->forceFill([
            'id' => $id,
            'hotel_id' => $hotel,
            'outlet_id' => $outlet,
            'status' => 'active',
            'availability_status' => $availability,
            'maximum_tables' => 5,
        ]);

        return $profile;
    }

    private function coverage(): WaiterCoverageRules
    {
        return app(WaiterCoverageRules::class);
    }

    public function test_primary_waiter_is_preferred(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1),
            $this->waiter(2),
            1,
            1
        );

        $this->assertSame(1, $selected->id);
    }

    public function test_backup_covers_primary_on_break(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1, 'on_break'),
            $this->waiter(2),
            1,
            1
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_backup_covers_off_duty_primary(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1, 'off_duty'),
            $this->waiter(2),
            1,
            1
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_busy_primary_retains_responsibility(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1, 'busy'),
            $this->waiter(2),
            1,
            1
        );

        $this->assertSame(1, $selected->id);
    }

    public function test_foreign_hotel_waiter_is_excluded(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1, 'available', 2, 1),
            null,
            1,
            1
        );

        $this->assertNull($selected);
    }

    public function test_foreign_outlet_waiter_is_excluded(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1, 'available', 1, 2),
            null,
            1,
            1
        );

        $this->assertNull($selected);
    }

    public function test_unavailable_waiters_return_null(): void
    {
        $selected = $this->coverage()->choose(
            $this->waiter(1, 'off_duty'),
            $this->waiter(2, 'on_break'),
            1,
            1
        );

        $this->assertNull($selected);
    }

    public function test_inactive_primary_is_excluded(): void
    {
        $primary = $this->waiter(1);

        $primary->status = 'inactive';

        $selected = $this->coverage()->choose(
            $primary,
            $this->waiter(2),
            1,
            1
        );

        $this->assertSame(2, $selected->id);
    }

    public function test_backup_coverage_can_be_disabled(): void
    {
        config([
            'waiter_assignment.allow_backup_waiters' => false,
        ]);

        $selected = $this->coverage()->choose(
            $this->waiter(1, 'off_duty'),
            $this->waiter(2),
            1,
            1
        );

        $this->assertNull($selected);
    }

    public function test_session_assignment_has_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new WaiterSessionAssignment)->getRouteKeyName()
        );
    }

    public function test_request_assignment_has_public_route_key(): void
    {
        $this->assertSame(
            'public_id',
            (new WaiterRequestAssignment)->getRouteKeyName()
        );
    }

    public function test_session_assignment_ownership_is_guarded(): void
    {
        $assignment = new WaiterSessionAssignment;

        foreach ([
            'outlet_id',
            'customer_session_id',
            'waiter_profile_id',
            'active_slot',
        ] as $field) {
            $this->assertFalse(
                $assignment->isFillable($field)
            );
        }
    }

    public function test_request_assignment_ownership_is_guarded(): void
    {
        $assignment = new WaiterRequestAssignment;

        foreach ([
            'customer_session_id',
            'customer_service_request_id',
            'waiter_session_assignment_id',
        ] as $field) {
            $this->assertFalse(
                $assignment->isFillable($field)
            );
        }
    }

    public function test_waiter_has_session_assignments(): void
    {
        $relationship =
            (new WaiterProfile)->sessionAssignments();

        $this->assertInstanceOf(
            HasMany::class,
            $relationship
        );

        $this->assertSame(
            'waiter_profile_id',
            $relationship->getForeignKeyName()
        );
    }

    public function test_session_assignment_has_request_relationship(): void
    {
        $relationship =
            (new WaiterSessionAssignment)
                ->requestAssignments();

        $this->assertInstanceOf(
            HasMany::class,
            $relationship
        );

        $this->assertSame(
            'waiter_session_assignment_id',
            $relationship->getForeignKeyName()
        );
    }

    public function test_history_details_use_array_cast(): void
    {
        $history = new WaiterAssignmentHistory;

        $history->details = [
            'source' => 'primary_table',
        ];

        $this->assertSame(
            'primary_table',
            $history->details['source']
        );
    }

    public function test_ended_session_assignment_is_not_active(): void
    {
        $assignment = new WaiterSessionAssignment;

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ]);

        $this->assertFalse(
            $assignment->isActive()
        );
    }

    public function test_ended_request_assignment_is_not_active(): void
    {
        $assignment = new WaiterRequestAssignment;

        $assignment->forceFill([
            'status' => 'ended',
            'ended_at' => now(),
        ]);

        $this->assertFalse(
            $assignment->isActive()
        );
    }
}
