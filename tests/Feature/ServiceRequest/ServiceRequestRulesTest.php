<?php

namespace Tests\Feature\ServiceRequest;

use App\Models\CustomerServiceRequest;
use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\ServiceRequest\Services\ServiceRequestAccessRules;
use App\Modules\ServiceRequest\Services\ServiceRequestInputService;
use App\Modules\ServiceRequest\Services\ServiceRequestStatusRules;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceRequestRulesTest extends TestCase
{
    private function statusRules(): ServiceRequestStatusRules
    {
        return app(ServiceRequestStatusRules::class);
    }

    private function accessRules(): ServiceRequestAccessRules
    {
        return app(ServiceRequestAccessRules::class);
    }

    private function inputService(): ServiceRequestInputService
    {
        return app(ServiceRequestInputService::class);
    }

    private function fixtures(
        string $status = 'active'
    ): array {
        $session = new CustomerSession;

        $session->forceFill([
            'id' => 10,
            'hotel_id' => 1,
            'outlet_id' => 2,
            'outlet_table_id' => 3,
            'status' => $status,
            'request_expires_at' => now()->addMinutes(10),
        ]);

        $participant = new CustomerSessionParticipant;

        $participant->forceFill([
            'id' => 20,
            'customer_session_id' => 10,
            'status' => 'active',
            'expires_at' => now()->addHour(),
            'revoked_at' => null,
        ]);

        $request = new CustomerServiceRequest;

        $request->forceFill([
            'id' => 30,
            'customer_session_id' => 10,
            'customer_session_participant_id' => 20,
            'request_type' => 'call_waiter',
            'status' => 'pending',
            'requested_at' => now(),
            'response_due_at' => now()->addMinute(),
        ]);

        return [$session, $participant, $request];
    }

    private function validInput(): array
    {
        return [
            'request_type' => 'call_waiter',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    public function test_four_request_types_exist(): void
    {
        $this->assertCount(
            4,
            config('service_requests.types')
        );
    }

    public function test_six_request_statuses_exist(): void
    {
        $this->assertCount(
            6,
            config('service_requests.statuses')
        );
    }

    public function test_twelve_permissions_exist(): void
    {
        $this->assertCount(
            12,
            config('service_request_permissions')
        );
    }

    public function test_pending_request_can_be_acknowledged(): void
    {
        $this->assertTrue(
            $this->statusRules()->canTransition(
                'pending', 'acknowledged'
            )
        );
    }

    public function test_acknowledged_request_can_start(): void
    {
        $this->assertTrue(
            $this->statusRules()->canTransition(
                'acknowledged', 'in_progress'
            )
        );
    }

    public function test_started_request_can_be_completed(): void
    {
        $this->assertTrue(
            $this->statusRules()->canTransition(
                'in_progress', 'completed'
            )
        );
    }

    public function test_pending_request_cannot_skip_acknowledgment(): void
    {
        $this->assertFalse(
            $this->statusRules()->canTransition(
                'pending', 'completed'
            )
        );
    }

    public function test_completed_request_cannot_reopen(): void
    {
        $this->assertFalse(
            $this->statusRules()->canTransition(
                'completed', 'pending'
            )
        );
    }

    public function test_cancelled_request_cannot_reopen(): void
    {
        $this->assertFalse(
            $this->statusRules()->canTransition(
                'cancelled', 'acknowledged'
            )
        );
    }

    public function test_unknown_status_is_rejected(): void
    {
        $this->assertFalse(
            $this->statusRules()->canTransition(
                'unknown', 'completed'
            )
        );
    }

    public function test_invalid_transition_throws_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->statusRules()->ensureTransition(
            'pending', 'completed'
        );
    }

    public function test_cancellation_requires_reason(): void
    {
        $this->assertTrue(
            $this->statusRules()->requiresReason(
                'cancelled'
            )
        );
    }

    public function test_rejection_requires_reason(): void
    {
        $this->assertTrue(
            $this->statusRules()->requiresReason(
                'rejected'
            )
        );
    }

    public function test_pending_request_can_be_withdrawn(): void
    {
        $this->assertTrue(
            $this->statusRules()->canCustomerWithdraw(
                'pending'
            )
        );
    }

    public function test_acknowledged_request_cannot_be_withdrawn_directly(): void
    {
        $this->assertFalse(
            $this->statusRules()->canCustomerWithdraw(
                'acknowledged'
            )
        );
    }

    public function test_active_customer_can_call_waiter(): void
    {
        [$session, $participant] = $this->fixtures();

        $this->assertTrue(
            $this->accessRules()->canCreate(
                $session, $participant, 'call_waiter'
            )
        );
    }

    public function test_pending_customer_can_call_waiter(): void
    {
        [$session, $participant] =
            $this->fixtures('pending');

        $this->assertTrue(
            $this->accessRules()->canCreate(
                $session, $participant, 'call_waiter'
            )
        );
    }

    public function test_pending_customer_cannot_make_order(): void
    {
        [$session, $participant] =
            $this->fixtures('pending');

        $this->assertFalse(
            $this->accessRules()->canCreate(
                $session, $participant, 'make_order'
            )
        );
    }

    public function test_active_customer_can_request_order(): void
    {
        [$session, $participant] = $this->fixtures();

        $this->assertTrue(
            $this->accessRules()->canCreate(
                $session, $participant, 'make_order'
            )
        );
    }

    public function test_payment_pending_customer_cannot_order(): void
    {
        [$session, $participant] =
            $this->fixtures('payment_pending');

        $this->assertFalse(
            $this->accessRules()->canCreate(
                $session, $participant, 'make_order'
            )
        );
    }

    public function test_payment_pending_customer_can_request_payment(): void
    {
        [$session, $participant] =
            $this->fixtures('payment_pending');

        $this->assertTrue(
            $this->accessRules()->canCreate(
                $session, $participant, 'request_payment'
            )
        );
    }

    public function test_completed_customer_cannot_create_request(): void
    {
        [$session, $participant] =
            $this->fixtures('completed');

        $this->assertFalse(
            $this->accessRules()->canCreate(
                $session, $participant, 'call_waiter'
            )
        );
    }

    public function test_expired_credential_cannot_create_request(): void
    {
        [$session, $participant] = $this->fixtures();

        $participant->expires_at = now()->subMinute();

        $this->assertFalse(
            $this->accessRules()->canCreate(
                $session, $participant, 'call_waiter'
            )
        );
    }

    public function test_revoked_credential_cannot_create_request(): void
    {
        [$session, $participant] = $this->fixtures();

        $participant->revoked_at = now();

        $this->assertFalse(
            $this->accessRules()->canCreate(
                $session, $participant, 'call_waiter'
            )
        );
    }

    public function test_customer_can_view_own_request(): void
    {
        $this->assertTrue(
            $this->accessRules()->canView(
                ...$this->fixtures()
            )
        );
    }

    public function test_customer_cannot_view_other_participants_request(): void
    {
        [$session, $participant, $request] =
            $this->fixtures();

        $request->customer_session_participant_id = 999;

        $this->assertFalse(
            $this->accessRules()->canView(
                $session, $participant, $request
            )
        );
    }

    public function test_cross_session_request_is_denied(): void
    {
        [$session, $participant, $request] =
            $this->fixtures();

        $request->customer_session_id = 999;

        $this->assertFalse(
            $this->accessRules()->canView(
                $session, $participant, $request
            )
        );
    }

    public function test_valid_request_input_is_accepted(): void
    {
        $data = $this->inputService()->validate(
            $this->validInput()
        );

        $this->assertSame(
            'call_waiter',
            $data['request_type']
        );
    }

    public function test_unknown_request_type_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->inputService()->validate([
            ...$this->validInput(),
            'request_type' => 'unknown',
        ]);
    }

    public function test_invalid_idempotency_key_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->inputService()->validate([
            ...$this->validInput(),
            'idempotency_key' => 'invalid',
        ]);
    }

    public function test_customer_cannot_set_priority(): void
    {
        $this->expectException(ValidationException::class);

        $this->inputService()->validate([
            ...$this->validInput(),
            'priority' => 'urgent',
        ]);
    }

    public function test_customer_cannot_set_status(): void
    {
        $this->expectException(ValidationException::class);

        $this->inputService()->validate([
            ...$this->validInput(),
            'status' => 'completed',
        ]);
    }

    public function test_customer_cannot_set_hotel_ownership(): void
    {
        $this->expectException(ValidationException::class);

        $this->inputService()->validate([
            ...$this->validInput(),
            'hotel_id' => 999,
        ]);
    }

    public function test_excessive_customer_note_is_rejected(): void
    {
        $this->expectException(ValidationException::class);

        $this->inputService()->validate([
            ...$this->validInput(),
            'customer_note' => str_repeat('A', 1001),
        ]);
    }

    public function test_customer_note_is_normalized(): void
    {
        $data = $this->inputService()->validate([
            ...$this->validInput(),
            'customer_note' => '  Bring water please.  ',
        ]);

        $this->assertSame(
            'Bring water please.',
            $data['customer_note']
        );
    }

    public function test_pending_request_can_be_overdue(): void
    {
        $request = $this->fixtures()[2];

        $request->response_due_at = now()->subMinute();

        $this->assertTrue($request->isOverdue());
    }

    public function test_acknowledged_request_is_not_overdue(): void
    {
        $request = $this->fixtures()[2];

        $request->status = 'acknowledged';

        $request->response_due_at = now()->subMinute();

        $this->assertFalse($request->isOverdue());
    }

    public function test_response_time_is_calculated(): void
    {
        $request = $this->fixtures()[2];

        $request->requested_at = now()->subSeconds(45);

        $request->acknowledged_at =
            $request->requested_at->copy()->addSeconds(45);

        $this->assertSame(
            45,
            $request->responseTimeSeconds()
        );
    }

    public function test_unanswered_request_has_no_response_time(): void
    {
        $request = $this->fixtures()[2];

        $this->assertNull(
            $request->responseTimeSeconds()
        );
    }

    public function test_request_uses_public_route_identifier(): void
    {
        $this->assertSame(
            'public_id',
            (new CustomerServiceRequest)->getRouteKeyName()
        );
    }

    public function test_request_ownership_fields_are_guarded(): void
    {
        $request = new CustomerServiceRequest;

        foreach ([
            'customer_session_id',
            'customer_session_participant_id',
            'status',
            'priority',
            'active_slot',
        ] as $field) {
            $this->assertFalse(
                $request->isFillable($field)
            );
        }
    }

    public function test_internal_request_fields_are_hidden(): void
    {
        $request = new CustomerServiceRequest;

        $request->forceFill([
            'active_slot' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $this->assertArrayNotHasKey(
            'active_slot',
            $request->toArray()
        );

        $this->assertArrayNotHasKey(
            'idempotency_key',
            $request->toArray()
        );
    }
}
