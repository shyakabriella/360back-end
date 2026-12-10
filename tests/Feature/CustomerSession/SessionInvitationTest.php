<?php

namespace Tests\Feature\CustomerSession;

use App\Models\CustomerSessionInvitation;
use App\Modules\CustomerSession\Services\CustomerTokenService;
use App\Modules\CustomerSession\Services\InvitationTokenService;
use InvalidArgumentException;
use Tests\TestCase;

class SessionInvitationTest extends TestCase
{
    private function invitation(): CustomerSessionInvitation
    {
        $invitation = new CustomerSessionInvitation;

        $invitation->forceFill([
            'expires_at' => now()->addMinutes(5),
            'used_at' => null,
            'revoked_at' => null,
        ]);

        return $invitation;
    }

    public function test_invitation_token_format(): void
    {
        $service = app(InvitationTokenService::class);

        $token = $service->generate();

        $this->assertSame(68, strlen($token));
        $this->assertStringStartsWith('csi_', $token);
        $this->assertTrue($service->isValidFormat($token));
    }

    public function test_invitation_tokens_are_unique(): void
    {
        $service = app(InvitationTokenService::class);

        $tokens = [];

        for ($i = 0; $i < 100; $i++) {
            $tokens[] = $service->generate();
        }

        $this->assertCount(100, array_unique($tokens));
    }

    public function test_invitation_token_hash(): void
    {
        $service = app(InvitationTokenService::class);

        $token = $service->generate();

        $this->assertSame(
            hash('sha256', $token),
            $service->hash($token)
        );
    }

    public function test_customer_token_is_not_an_invitation(): void
    {
        $token = app(CustomerTokenService::class)->generate();

        $this->assertFalse(
            app(InvitationTokenService::class)
                ->isValidFormat($token)
        );
    }

    public function test_invitation_is_not_customer_access_token(): void
    {
        $token = app(InvitationTokenService::class)->generate();

        $this->assertFalse(
            app(CustomerTokenService::class)
                ->isValidFormat($token)
        );
    }

    public function test_invalid_invitation_cannot_be_hashed(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        app(InvitationTokenService::class)->hash('invalid');
    }

    public function test_unused_invitation_is_usable(): void
    {
        $this->assertTrue(
            $this->invitation()->isUsable()
        );
    }

    public function test_used_invitation_is_unusable(): void
    {
        $invitation = $this->invitation();

        $invitation->used_at = now();

        $this->assertFalse($invitation->isUsable());
    }

    public function test_revoked_invitation_is_unusable(): void
    {
        $invitation = $this->invitation();

        $invitation->revoked_at = now();

        $this->assertFalse($invitation->isUsable());
    }

    public function test_expired_invitation_is_unusable(): void
    {
        $invitation = $this->invitation();

        $invitation->expires_at = now()->subSecond();

        $this->assertFalse($invitation->isUsable());
    }

    public function test_missing_expiration_is_unusable(): void
    {
        $invitation = $this->invitation();

        $invitation->expires_at = null;

        $this->assertFalse($invitation->isUsable());
    }

    public function test_invitation_hash_is_hidden(): void
    {
        $invitation = $this->invitation();

        $invitation->token_hash = hash(
            'sha256', 'test'
        );

        $this->assertArrayNotHasKey(
            'token_hash',
            $invitation->toArray()
        );
    }

    public function test_invitation_fields_are_guarded(): void
    {
        $invitation = $this->invitation();

        foreach ([
            'customer_session_id',
            'token_hash',
            'expires_at',
            'used_at',
        ] as $field) {
            $this->assertFalse(
                $invitation->isFillable($field)
            );
        }
    }
}
