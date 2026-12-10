<?php

namespace Tests\Feature\QrCode;

use App\Models\TableQrCode;
use App\Modules\QrCode\Services\QrImageService;
use App\Modules\QrCode\Services\QrTokenService;
use App\Modules\QrCode\Services\TableQrCodeService;
use InvalidArgumentException;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    private function tokens(): QrTokenService
    {
        return app(QrTokenService::class);
    }

    public function test_token_has_sixty_four_characters(): void
    {
        $this->assertSame(
            64,
            strlen($this->tokens()->generate())
        );
    }

    public function test_token_format_is_valid(): void
    {
        $this->assertTrue(
            $this->tokens()->isValidFormat(
                $this->tokens()->generate()
            )
        );
    }

    public function test_generated_tokens_are_unique(): void
    {
        $tokens = [];

        for ($i = 0; $i < 100; $i++) {
            $tokens[] = $this->tokens()->generate();
        }

        $this->assertCount(
            100,
            array_unique($tokens)
        );
    }

    public function test_token_hash_is_correct(): void
    {
        $token = $this->tokens()->generate();

        $this->assertSame(
            hash('sha256', $token),
            $this->tokens()->hash($token)
        );
    }

    public function test_token_matches_its_hash(): void
    {
        $token = $this->tokens()->generate();

        $this->assertTrue(
            $this->tokens()->matches(
                $token,
                $this->tokens()->hash($token)
            )
        );
    }

    public function test_different_token_does_not_match(): void
    {
        $token = $this->tokens()->generate();

        $this->assertFalse(
            $this->tokens()->matches(
                $this->tokens()->generate(),
                $this->tokens()->hash($token)
            )
        );
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->assertFalse(
            $this->tokens()->isValidFormat('123')
        );
    }

    public function test_invalid_token_cannot_be_hashed(): void
    {
        $this->expectException(
            InvalidArgumentException::class
        );

        $this->tokens()->hash('invalid');
    }

    public function test_customer_url_contains_token(): void
    {
        config([
            'table_qr.customer_url' => 'https://example.com',
        ]);

        $token = $this->tokens()->generate();

        $this->assertSame(
            'https://example.com/service/table/'.$token,
            $this->tokens()->customerUrl($token)
        );
    }

    public function test_qr_image_is_svg(): void
    {
        config([
            'table_qr.customer_url' => 'https://example.com',
        ]);

        $svg = app(QrImageService::class)->svg(
            $this->tokens()->generate()
        );

        $this->assertStringContainsString(
            '<svg',
            $svg
        );

        $this->assertStringContainsString(
            '</svg>',
            $svg
        );
    }

    public function test_active_qr_code(): void
    {
        $qr = new TableQrCode;

        $qr->status = 'active';
        $qr->revoked_at = null;

        $this->assertTrue($qr->isActive());
    }

    public function test_revoked_qr_code_is_inactive(): void
    {
        $qr = new TableQrCode;

        $qr->status = 'revoked';
        $qr->revoked_at = now();

        $this->assertFalse($qr->isActive());
    }

    public function test_token_is_hidden_from_json(): void
    {
        $qr = new TableQrCode;

        $qr->token = $this->tokens()->generate();

        $qr->token_hash = $this->tokens()->hash(
            $qr->token
        );

        $data = $qr->toArray();

        $this->assertArrayNotHasKey('token', $data);
        $this->assertArrayNotHasKey('token_hash', $data);
    }

    public function test_token_is_encrypted(): void
    {
        $qr = new TableQrCode;

        $token = $this->tokens()->generate();

        $qr->token = $token;

        $this->assertNotSame(
            $token,
            $qr->getAttributes()['token']
        );

        $this->assertSame($token, $qr->token);
    }

    public function test_eight_permissions_exist(): void
    {
        $this->assertCount(
            8,
            config('qr_code_permissions')
        );
    }

    public function test_qr_service_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            TableQrCodeService::class,
            app(TableQrCodeService::class)
        );
    }

    public function test_qr_tenant_fields_are_protected(): void
    {
        $qr = new TableQrCode;

        $this->assertFalse($qr->isFillable('hotel_id'));

        $this->assertFalse(
            $qr->isFillable('outlet_table_id')
        );

        $this->assertFalse($qr->isFillable('token'));
    }
}
