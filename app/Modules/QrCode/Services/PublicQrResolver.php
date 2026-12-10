<?php

namespace App\Modules\QrCode\Services;

use App\Models\TableQrCode;
use App\Modules\Outlet\Services\OutletScheduleService;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\Settings\Services\HotelSettingsService;
use Carbon\CarbonImmutable;

class PublicQrResolver
{
    public function __construct(
        private QrTokenService $tokens,
        private QrAvailabilityRules $availability,
        private HotelQrAccessVerifier $hotels,
        private OutletScheduleService $schedule,
        private HotelSettingsService $settings
    ) {}

    public function resolve(string $token): array
    {
        abort_unless(
            $this->tokens->isValidFormat($token),
            404
        );

        $qr = TableQrCode::query()
            ->where(
                'token_hash',
                $this->tokens->hash($token)
            )
            ->with([
                'hotel',
                'outletTable.outlet',
                'outletTable.serviceArea',
            ])
            ->first();

        abort_unless($qr, 404);

        $hotel = $qr->hotel;
        $table = $qr->outletTable;
        $outlet = $table?->outlet;

        abort_unless(
            $hotel && $table && $outlet,
            404
        );

        abort_unless(
            $this->availability->allowsAccess(
                $qr, $table, $outlet
            ),
            404
        );

        abort_unless(
            $this->hotels->allowsQrAccess($hotel),
            404
        );

        if ($table->service_area_id) {
            abort_unless(
                $table->serviceArea &&
                $table->serviceArea->status === 'active' &&
                (int) $table->serviceArea->outlet_id === (int) $outlet->id,
                404
            );
        }

        abort_unless(
            $this->settings->get(
                $hotel,
                'restaurant.qr_ordering_enabled'
            ),
            404
        );

        $timezone = $this->settings->get(
            $hotel,
            'general.timezone'
        );

        $operational = $this->schedule->isOperational(
            $outlet,
            CarbonImmutable::now($timezone)
        );

        return [
            'hotel' => [
                'name' => $hotel->name,
            ],

            'outlet' => [
                'public_id' => $outlet->public_id,
                'name' => $outlet->name,
                'type' => $outlet->type,
            ],

            'table' => [
                'public_id' => $table->public_id,
                'name' => $table->name,
                'code' => $table->code,
            ],

            'service_available' => $operational,

            'features' => [
                'call_waiter' => $operational &&
                    $this->settings->get(
                        $hotel,
                        'restaurant.call_waiter_enabled'
                    ),

                'make_order' => $operational,

                'to_pay' => $operational &&
                    $this->settings->get(
                        $hotel,
                        'restaurant.payment_request_enabled'
                    ),

                'cancel' => $operational &&
                    $this->settings->get(
                        $hotel,
                        'restaurant.order_cancellation_enabled'
                    ),
            ],
        ];
    }
}
