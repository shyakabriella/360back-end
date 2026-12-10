<?php

namespace Tests\Feature\ServiceRequest;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\ServiceRequest\Contracts\ServiceRequestAssignmentVerifier;
use App\Modules\ServiceRequest\Contracts\ServiceRequestResolutionVerifier;
use App\Modules\ServiceRequest\Policies\ServiceRequestAuthorization;
use App\Modules\ServiceRequest\Resources\CustomerServiceRequestResource;
use App\Modules\ServiceRequest\Services\ServiceRequestAccessRules;
use App\Modules\ServiceRequest\Services\ServiceRequestLifecycleService;
use App\Modules\ServiceRequest\Services\ServiceRequestPriorityService;
use App\Modules\ServiceRequest\Services\ServiceRequestStatusRules;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceRequestOperationsTest extends TestCase
{
    private function priorityService(): ServiceRequestPriorityService
    {
        return new ServiceRequestPriorityService(
            $this->createMock(
                ServiceRequestLifecycleService::class
            )
        );
    }

    private function records(): array
    {
        $session = new CustomerSession;

        $session->forceFill([
            'id' => 1,
            'status' => 'active',
        ]);

        $participant = new CustomerSessionParticipant;

        $participant->forceFill([
            'id' => 2,
            'customer_session_id' => 1,
            'status' => 'active',
            'expires_at' => now()->addHour(),
        ]);

        $request = new CustomerServiceRequest;

        $request->forceFill([
            'id' => 3,
            'customer_session_id' => 1,
            'customer_session_participant_id' => 2,
            'request_type' => 'call_waiter',
            'status' => 'pending',
            'priority' => 'normal',
            'staff_note' => 'Internal note',
            'idempotency_key' => 'private-key',
            'active_slot' => 1,
        ]);

        return [$session, $participant, $request];
    }

    public function test_customer_resource_hides_private_fields(): void
    {
        $request = $this->records()[2];

        $data = (new CustomerServiceRequestResource($request))
            ->toArray(Request::create('/'));

        foreach ([
            'id',
            'customer_session_id',
            'customer_session_participant_id',
            'staff_note',
            'idempotency_key',
            'active_slot',
            'priority',
            'closure_reason',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $data);
        }
    }

    public function test_customer_resource_shows_request_type(): void
    {
        $request = $this->records()[2];

        $data = (new CustomerServiceRequestResource($request))
            ->toArray(Request::create('/'));

        $this->assertSame(
            'call_waiter',
            $data['request_type']
        );
    }

    public function test_pending_resource_allows_withdrawal(): void
    {
        $request = $this->records()[2];

        $data = (new CustomerServiceRequestResource($request))
            ->toArray(Request::create('/'));

        $this->assertTrue($data['can_withdraw']);
    }

    public function test_acknowledged_resource_blocks_withdrawal(): void
    {
        $request = $this->records()[2];

        $request->status = 'acknowledged';

        $data = (new CustomerServiceRequestResource($request))
            ->toArray(Request::create('/'));

        $this->assertFalse($data['can_withdraw']);
    }

    public function test_customer_can_withdraw_own_pending_request(): void
    {
        $this->assertTrue(
            app(ServiceRequestAccessRules::class)
                ->canWithdraw(...$this->records())
        );
    }

    public function test_customer_cannot_withdraw_foreign_request(): void
    {
        [$session, $participant, $request] = $this->records();

        $request->customer_session_participant_id = 999;

        $this->assertFalse(
            app(ServiceRequestAccessRules::class)
                ->canWithdraw(
                    $session, $participant, $request
                )
        );
    }

    public function test_customer_cannot_withdraw_completed_request(): void
    {
        [$session, $participant, $request] = $this->records();

        $request->status = 'completed';

        $this->assertFalse(
            app(ServiceRequestAccessRules::class)
                ->canWithdraw(
                    $session, $participant, $request
                )
        );
    }

    public function test_revoked_customer_cannot_withdraw_request(): void
    {
        [$session, $participant, $request] = $this->records();

        $participant->revoked_at = now();

        $this->assertFalse(
            app(ServiceRequestAccessRules::class)
                ->canWithdraw(
                    $session, $participant, $request
                )
        );
    }

    public function test_high_priority_is_accepted(): void
    {
        $data = $this->priorityService()->validateInput([
            'priority' => 'high',
            'reason' => 'Customer requires faster assistance',
        ]);

        $this->assertSame('high', $data['priority']);
    }

    public function test_urgent_priority_is_accepted(): void
    {
        $data = $this->priorityService()->validateInput([
            'priority' => 'urgent',
            'reason' => 'Supervisor escalation',
        ]);

        $this->assertSame('urgent', $data['priority']);
    }

    public function test_unknown_priority_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->priorityService()->validateInput([
            'priority' => 'unknown',
            'reason' => 'Test',
        ]);
    }

    public function test_priority_change_requires_reason(): void
    {
        $this->expectException(ValidationException::class);

        $this->priorityService()->validateInput([
            'priority' => 'high',
        ]);
    }

    public function test_terminal_requests_cannot_reopen(): void
    {
        $rules = app(ServiceRequestStatusRules::class);

        foreach ([
            'completed',
            'cancelled',
            'rejected',
        ] as $status) {
            $this->assertFalse(
                $rules->canTransition(
                    $status,
                    'pending'
                )
            );
        }
    }

    public function test_reversed_timestamps_do_not_produce_response_time(): void
    {
        $request = $this->records()[2];

        $request->requested_at = now();

        $request->acknowledged_at = now()->subMinute();

        $this->assertNull(
            $request->responseTimeSeconds()
        );
    }

    public function test_assignment_verifier_contract_exists(): void
    {
        $this->assertTrue(
            interface_exists(
                ServiceRequestAssignmentVerifier::class
            )
        );
    }

    public function test_resolution_verifier_contract_exists(): void
    {
        $this->assertTrue(
            interface_exists(
                ServiceRequestResolutionVerifier::class
            )
        );
    }

    public function test_staff_authorization_service_resolves(): void
    {
        $this->assertInstanceOf(
            ServiceRequestAuthorization::class,
            app(ServiceRequestAuthorization::class)
        );
    }
}
