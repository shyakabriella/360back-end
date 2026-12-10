<?php

namespace Tests\Feature\CustomerSession;

use App\Models\CustomerSession;
use App\Models\CustomerSessionParticipant;
use App\Modules\CustomerSession\Resources\CustomerSessionResource;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\CustomerSession\Services\ParticipantAccessRules;
use App\Modules\CustomerSession\Services\SessionExpirationService;
use App\Modules\CustomerSession\Services\SessionStatusRules;
use Illuminate\Http\Request;
use Tests\TestCase;

class SessionSafetyTest extends TestCase
{
    public function test_public_resource_hides_internal_identifiers(): void
    {
        $session = new CustomerSession;

        $session->forceFill([
            'id' => 1,
            'hotel_id' => 2,
            'outlet_id' => 3,
            'outlet_table_id' => 4,
            'active_slot' => 1,
            'status' => 'active',
            'guest_count' => 2,
        ]);

        $resource = (new CustomerSessionResource($session))
            ->toArray(Request::create('/'));

        foreach ([
            'id',
            'hotel_id',
            'outlet_id',
            'outlet_table_id',
            'active_slot',
        ] as $field) {
            $this->assertArrayNotHasKey($field, $resource);
        }
    }

    public function test_terminal_sessions_do_not_occupy_tables(): void
    {
        $rules = app(SessionStatusRules::class);

        foreach (['completed', 'cancelled', 'expired'] as $status) {
            $this->assertFalse($rules->occupiesTable($status));
        }
    }

    public function test_pending_session_cannot_request_payment(): void
    {
        $this->assertFalse(
            app(SessionStatusRules::class)
                ->canRequestPayment('pending')
        );
    }

    public function test_payment_pending_visit_remains_live(): void
    {
        $session = new CustomerSession;

        $session->status = 'payment_pending';

        $this->assertTrue($session->isLive());
        $this->assertFalse($session->isTerminal());
    }

    public function test_revoked_credential_is_invalid(): void
    {
        $participant = new CustomerSessionParticipant;

        $participant->forceFill([
            'status' => 'revoked',
            'expires_at' => now()->addHour(),
            'revoked_at' => now(),
        ]);

        $this->assertFalse(
            $participant->hasValidCredential()
        );
    }

    public function test_missing_expiration_is_invalid(): void
    {
        $participant = new CustomerSessionParticipant;

        $participant->forceFill([
            'status' => 'active',
            'expires_at' => null,
        ]);

        $this->assertFalse(
            $participant->hasValidCredential()
        );
    }

    public function test_unsaved_models_do_not_share_session_access(): void
    {
        $this->assertFalse(
            app(ParticipantAccessRules::class)->belongsToSession(
                new CustomerSessionParticipant,
                new CustomerSession
            )
        );
    }

    public function test_expiration_service_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            SessionExpirationService::class,
            app(SessionExpirationService::class)
        );
    }

    public function test_employee_token_format_is_rejected(): void
    {
        $this->assertFalse(
            app(CustomerTokenService::class)
                ->isValidFormat('1|employee-token')
        );
    }

    public function test_automatic_join_is_disabled(): void
    {
        $this->assertFalse(
            config('customer_sessions.allow_automatic_join')
        );
    }
}
