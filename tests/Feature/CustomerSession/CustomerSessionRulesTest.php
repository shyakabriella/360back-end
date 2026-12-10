<?php

namespace Tests\Feature\CustomerSession;

use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\CustomerSession\Services\ParticipantAccessRules;
use App\Modules\CustomerSession\Services\ParticipantCredentialService;
use App\Modules\CustomerSession\Services\SessionStatusRules;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class CustomerSessionRulesTest extends TestCase
{
    private function rules(): SessionStatusRules
    {
        return app(SessionStatusRules::class);
    }

    private function tokens(): CustomerTokenService
    {
        return app(CustomerTokenService::class);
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
            'participant_type' => 'host',
            'status' => 'active',
            'expires_at' => now()->addMinutes(180),
            'revoked_at' => null,
        ]);

        return [$participant, $session];
    }

    private function access(): ParticipantAccessRules
    {
        return app(ParticipantAccessRules::class);
    }

    public function test_six_session_statuses_exist(): void
    {
        $this->assertCount(
            6,
            config('customer_sessions.statuses')
        );
    }

    public function test_twelve_permissions_exist(): void
    {
        $this->assertCount(
            12,
            config('customer_session_permissions')
        );
    }

    public function test_pending_session_can_be_activated(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition('pending', 'active')
        );
    }

    public function test_pending_session_can_expire(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition('pending', 'expired')
        );
    }

    public function test_active_session_can_request_payment(): void
    {
        $this->assertTrue(
            $this->rules()->canTransition(
                'active',
                'payment_pending'
            )
        );
    }

    public function test_active_session_cannot_expire_automatically(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition('active', 'expired')
        );

        $this->assertFalse(
            $this->rules()->canAutomaticallyExpire('active')
        );
    }

    public function test_payment_pending_session_cannot_expire(): void
    {
        $this->assertFalse(
            $this->rules()->canAutomaticallyExpire(
                'payment_pending'
            )
        );
    }

    public function test_completed_session_cannot_reopen(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition('completed', 'active')
        );
    }

    public function test_cancelled_session_cannot_reopen(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition('cancelled', 'active')
        );
    }

    public function test_expired_session_cannot_reopen(): void
    {
        $this->assertFalse(
            $this->rules()->canTransition('expired', 'active')
        );
    }

    public function test_invalid_transition_throws_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->rules()->ensureTransition(
            'completed',
            'active'
        );
    }

    public function test_pending_session_does_not_occupy_table(): void
    {
        $this->assertFalse(
            $this->rules()->occupiesTable('pending')
        );
    }

    public function test_active_session_occupies_table(): void
    {
        $this->assertTrue(
            $this->rules()->occupiesTable('active')
        );
    }

    public function test_payment_pending_session_occupies_table(): void
    {
        $this->assertTrue(
            $this->rules()->occupiesTable('payment_pending')
        );
    }

    public function test_completion_requires_financial_clearance(): void
    {
        $this->assertTrue(
            $this->rules()->requiresFinancialClearance(
                'active',
                'completed'
            )
        );
    }

    public function test_live_cancellation_requires_financial_clearance(): void
    {
        $this->assertTrue(
            $this->rules()->requiresFinancialClearance(
                'payment_pending',
                'cancelled'
            )
        );
    }

    public function test_pending_cancellation_does_not_require_clearance(): void
    {
        $this->assertFalse(
            $this->rules()->requiresFinancialClearance(
                'pending',
                'cancelled'
            )
        );
    }

    public function test_customer_token_format(): void
    {
        $token = $this->tokens()->generate();

        $this->assertSame(68, strlen($token));

        $this->assertStringStartsWith('cst_', $token);

        $this->assertTrue(
            $this->tokens()->isValidFormat($token)
        );
    }

    public function test_customer_tokens_are_unique(): void
    {
        $tokens = [];

        for ($i = 0; $i < 100; $i++) {
            $tokens[] = $this->tokens()->generate();
        }

        $this->assertCount(100, array_unique($tokens));
    }

    public function test_customer_token_matches_hash(): void
    {
        $token = $this->tokens()->generate();

        $this->assertTrue(
            $this->tokens()->matches(
                $token,
                $this->tokens()->hash($token)
            )
        );
    }

    public function test_qr_token_is_not_a_customer_token(): void
    {
        $this->assertFalse(
            $this->tokens()->isValidFormat(
                bin2hex(random_bytes(32))
            )
        );
    }

    public function test_invalid_token_cannot_be_hashed(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        $this->tokens()->hash('invalid');
    }

    public function test_active_participant_can_access_session(): void
    {
        $this->assertTrue(
            $this->access()->canAccess(
                ...$this->fixtures()
            )
        );
    }

    public function test_expired_participant_cannot_access_session(): void
    {
        [$participant, $session] = $this->fixtures();

        $participant->expires_at = now()->subMinute();

        $this->assertFalse(
            $this->access()->canAccess(
                $participant,
                $session
            )
        );

        $this->assertTrue($session->isLive());
    }

    public function test_revoked_participant_cannot_access_session(): void
    {
        [$participant, $session] = $this->fixtures();

        $participant->revoked_at = now();

        $this->assertFalse(
            $this->access()->canAccess(
                $participant,
                $session
            )
        );
    }

    public function test_cross_session_access_is_denied(): void
    {
        [$participant, $session] = $this->fixtures();

        $participant->customer_session_id = 99;

        $this->assertFalse(
            $this->access()->canAccess(
                $participant,
                $session
            )
        );
    }

    public function test_pending_participant_cannot_place_order(): void
    {
        $this->assertFalse(
            $this->access()->canPlaceOrder(
                ...$this->fixtures('pending')
            )
        );
    }

    public function test_active_participant_can_place_order(): void
    {
        $this->assertTrue(
            $this->access()->canPlaceOrder(
                ...$this->fixtures('active')
            )
        );
    }

    public function test_payment_pending_blocks_new_orders(): void
    {
        $this->assertFalse(
            $this->access()->canPlaceOrder(
                ...$this->fixtures('payment_pending')
            )
        );
    }

    public function test_customer_can_request_payment(): void
    {
        $this->assertTrue(
            $this->access()->canRequestPayment(
                ...$this->fixtures('active')
            )
        );
    }

    public function test_completed_session_access_is_denied(): void
    {
        $this->assertFalse(
            $this->access()->canAccess(
                ...$this->fixtures('completed')
            )
        );
    }

    public function test_customer_cannot_access_another_participants_order(): void
    {
        [$participant, $session] = $this->fixtures();

        $this->assertFalse(
            $this->access()->canAccessParticipantOrder(
                $participant,
                $session,
                999
            )
        );
    }

    public function test_customer_can_access_own_order(): void
    {
        [$participant, $session] = $this->fixtures();

        $this->assertTrue(
            $this->access()->canAccessParticipantOrder(
                $participant,
                $session,
                20
            )
        );
    }

    public function test_participant_token_hash_is_hidden(): void
    {
        [$participant] = $this->fixtures();

        $participant->token_hash = hash(
            'sha256',
            'test-token'
        );

        $this->assertArrayNotHasKey(
            'token_hash',
            $participant->toArray()
        );
    }

    public function test_session_fields_are_protected(): void
    {
        $session = new CustomerSession;

        $this->assertFalse($session->isFillable('hotel_id'));

        $this->assertFalse($session->isFillable('status'));

        $this->assertFalse($session->isFillable('active_slot'));

        $this->assertFalse(
            $session->isFillable('outlet_table_id')
        );
    }

    public function test_credential_service_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            ParticipantCredentialService::class,
            app(ParticipantCredentialService::class)
        );
    }

    public function test_expired_pending_request_is_denied(): void
    {
        [$participant, $session] = $this->fixtures('pending');

        $session->request_expires_at = now()->subMinute();

        $this->assertTrue($session->isPendingExpired());

        $this->assertFalse(
            $this->access()->canAccess(
                $participant,
                $session
            )
        );
    }
}
