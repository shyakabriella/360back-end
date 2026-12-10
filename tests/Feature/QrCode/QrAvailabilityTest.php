<?php

namespace Tests\Feature\QrCode;

use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\TableQrCode;
use App\Modules\QrCode\Services\BulkQrCodeService;
use App\Modules\QrCode\Services\QrAvailabilityRules;
use App\Modules\QrCode\Services\QrImageService;
use App\Modules\QrCode\Services\QrTokenService;
use InvalidArgumentException;
use Tests\TestCase;

class QrAvailabilityTest extends TestCase
{
    private function fixtures(): array
    {
        $outlet = new Outlet;

        $outlet->forceFill([
            'id' => 10,
            'hotel_id' => 1,
            'status' => 'active',
            'qr_ordering_enabled' => true,
            'dine_in_enabled' => true,
        ]);

        $table = new OutletTable;

        $table->forceFill([
            'id' => 100,
            'hotel_id' => 1,
            'outlet_id' => 10,
            'status' => 'active',
            'service_status' => 'available',
            'qr_ordering_enabled' => true,
        ]);

        $qr = new TableQrCode;

        $qr->forceFill([
            'hotel_id' => 1,
            'outlet_table_id' => 100,
            'status' => 'active',
            'revoked_at' => null,
        ]);

        return [$qr, $table, $outlet];
    }

    private function allows(array $fixtures): bool
    {
        return app(QrAvailabilityRules::class)
            ->allowsAccess(...$fixtures);
    }

    public function test_active_qr_and_table_are_allowed(): void
    {
        $this->assertTrue(
            $this->allows($this->fixtures())
        );
    }

    public function test_revoked_qr_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[0]->status = 'revoked';

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_inactive_table_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->status = 'inactive';

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_inactive_outlet_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[2]->status = 'inactive';

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_table_qr_ordering_disabled(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->qr_ordering_enabled = false;

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_outlet_qr_ordering_disabled(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[2]->qr_ordering_enabled = false;

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_cleaning_table_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->service_status = 'cleaning';

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_out_of_service_table_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->service_status = 'out_of_service';

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_occupied_table_can_be_identified(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->service_status = 'occupied';

        $this->assertTrue($this->allows($fixtures));
    }

    public function test_cross_hotel_qr_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[0]->hotel_id = 2;

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_cross_outlet_table_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->outlet_id = 99;

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_wrong_table_qr_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[0]->outlet_table_id = 999;

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_archived_table_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[1]->deleted_at = now();

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_dine_in_disabled_is_denied(): void
    {
        $fixtures = $this->fixtures();

        $fixtures[2]->dine_in_enabled = false;

        $this->assertFalse($this->allows($fixtures));
    }

    public function test_invalid_customer_url_is_rejected(): void
    {
        config([
            'table_qr.customer_url' => 'javascript:alert(1)',
        ]);

        $tokens = app(QrTokenService::class);

        $this->expectException(
            InvalidArgumentException::class
        );

        $tokens->customerUrl($tokens->generate());
    }

    public function test_bulk_service_can_be_resolved(): void
    {
        $this->assertInstanceOf(
            BulkQrCodeService::class,
            app(BulkQrCodeService::class)
        );
    }

    public function test_printable_card_escapes_hotel_name(): void
    {
        $html = view('qr-codes.table-card', [
            'hotelName' => '<script>alert(1)</script>',
            'outletName' => 'Main Restaurant',
            'tableCode' => 'T001',
            'qrImage' => base64_encode('<svg></svg>'),
        ])->render();

        $this->assertStringNotContainsString(
            '<script>alert(1)</script>',
            $html
        );

        $this->assertStringContainsString(
            'T001',
            $html
        );
    }

    public function test_printable_card_contains_qr_image(): void
    {
        config([
            'table_qr.customer_url' => 'https://example.com',
        ]);

        $token = app(QrTokenService::class)->generate();

        $image = app(QrImageService::class)->svg($token);

        $html = view('qr-codes.table-card', [
            'hotelName' => 'Test Hotel',
            'outletName' => 'Main Restaurant',
            'tableCode' => 'T001',
            'qrImage' => base64_encode($image),
        ])->render();

        $this->assertStringContainsString(
            'data:image/svg+xml;base64,',
            $html
        );

        $this->assertStringContainsString(
            base64_encode($image),
            $html
        );
    }
}
