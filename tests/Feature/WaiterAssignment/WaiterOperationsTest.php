<?php

namespace Tests\Feature\WaiterAssignment;

use App\Models\CustomerServiceRequest;
use App\Models\User;
use App\Models\WaiterProfile;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Modules\ServiceRequest\Contracts\ServiceRequestAssignmentVerifier;
use App\Modules\WaiterAssignment\Contracts\WaiterEligibilityVerifier;
use App\Modules\WaiterAssignment\Policies\WaiterServiceRequestVerifier;
use App\Modules\WaiterAssignment\Resources\WaiterProfileResource;
use App\Modules\WaiterAssignment\Services\WaiterAvailabilityRules;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Tests\TestCase;

class WaiterOperationsTest extends TestCase
{
    private function verifier(): WaiterServiceRequestVerifier
    {
        return new WaiterServiceRequestVerifier(
            $this->createMock(
                WaiterEligibilityVerifier::class
            ),
            app(WaiterAvailabilityRules::class)
        );
    }

    public function test_assignment_verifier_implements_contract(): void
    {
        $this->assertInstanceOf(
            ServiceRequestAssignmentVerifier::class,
            $this->verifier()
        );
    }

    public function test_unsaved_user_cannot_manage_request(): void
    {
        $request = new CustomerServiceRequest;

        $request->forceFill([
            'id' => 1,
            'status' => 'pending',
        ]);

        $this->assertFalse(
            $this->verifier()->canManage(
                new User,
                $request
            )
        );
    }

    public function test_unsaved_request_cannot_be_managed(): void
    {
        $user = new User;
        $user->id = 1;

        $request = new CustomerServiceRequest;
        $request->status = 'pending';

        $this->assertFalse(
            $this->verifier()->canManage(
                $user,
                $request
            )
        );
    }

    public function test_terminal_request_is_not_actionable(): void
    {
        $user = new User;
        $user->id = 1;

        foreach ([
            'completed',
            'cancelled',
            'rejected',
        ] as $status) {
            $request = new CustomerServiceRequest;

            $request->forceFill([
                'id' => 1,
                'status' => $status,
            ]);

            $this->assertFalse(
                $this->verifier()->canManage(
                    $user,
                    $request
                )
            );
        }
    }

    public function test_profile_resource_hides_internal_ids(): void
    {
        $profile = new WaiterProfile;

        $profile->forceFill([
            'id' => 1,
            'hotel_id' => 1,
            'outlet_id' => 2,
            'user_id' => 3,
            'created_by' => 4,
            'updated_by' => 4,
            'status' => 'active',
            'availability_status' => 'available',
            'maximum_tables' => 5,
        ]);

        $data = (new WaiterProfileResource($profile))
            ->resolve(Request::create('/'));

        foreach ([
            'id',
            'hotel_id',
            'outlet_id',
            'user_id',
            'created_by',
            'updated_by',
            'password',
            'email',
        ] as $field) {
            $this->assertArrayNotHasKey(
                $field,
                $data
            );
        }

        $this->assertSame(
            5,
            $data['maximum_tables']
        );
    }

    public function test_request_assignment_has_session_relationship(): void
    {
        $relationship = (new WaiterRequestAssignment)
            ->sessionAssignment();

        $this->assertInstanceOf(
            BelongsTo::class,
            $relationship
        );

        $this->assertInstanceOf(
            WaiterSessionAssignment::class,
            $relationship->getRelated()
        );

        $this->assertSame(
            'waiter_session_assignment_id',
            $relationship->getForeignKeyName()
        );
    }

    public function test_request_assignment_has_service_request_relationship(): void
    {
        $relationship = (new WaiterRequestAssignment)
            ->customerServiceRequest();

        $this->assertInstanceOf(
            CustomerServiceRequest::class,
            $relationship->getRelated()
        );
    }

    public function test_session_assignment_hides_active_slot(): void
    {
        $assignment = new WaiterSessionAssignment;

        $assignment->active_slot = 1;

        $this->assertArrayNotHasKey(
            'active_slot',
            $assignment->toArray()
        );
    }

    public function test_request_assignment_hides_active_slot(): void
    {
        $assignment = new WaiterRequestAssignment;

        $assignment->active_slot = 1;

        $this->assertArrayNotHasKey(
            'active_slot',
            $assignment->toArray()
        );
    }
}
