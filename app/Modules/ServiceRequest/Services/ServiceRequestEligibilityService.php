<?php

namespace App\Modules\ServiceRequest\Services;

use App\Models\CustomerSession;
use App\Modules\Outlet\Services\OutletScheduleService;
use App\Modules\QrCode\Contracts\HotelQrAccessVerifier;
use App\Modules\Settings\Services\HotelSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class ServiceRequestEligibilityService
{
    public function __construct(
        private HotelQrAccessVerifier $hotels,
        private HotelSettingsService $settings,
        private OutletScheduleService $schedule
    ) {}

    public function ensureContext(CustomerSession $session): void
    {
        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $table = $session->outletTable;

        abort_unless(
            $hotel &&
            $outlet &&
            $table &&
            $this->hotels->allowsQrAccess($hotel),
            403
        );

        abort_unless(
            (int) $outlet->hotel_id === (int) $hotel->id &&
            (int) $table->hotel_id === (int) $hotel->id &&
            (int) $table->outlet_id === (int) $outlet->id,
            403
        );
    }

    public function ensureAllowed(CustomerSession $session, string $type): void
    {
        $this->ensureContext($session);

        $hotel = $session->hotel;
        $outlet = $session->outlet;
        $table = $session->outletTable;

        $setting = config(
            'service_requests.feature_settings.'.$type
        );

        if (
            ! is_string($setting) ||
            ! $this->settings->get($hotel, $setting)
        ) {
            throw ValidationException::withMessages([
                'request_type' => 'This customer service is disabled.',
            ]);
        }

        if ($session->isLive()) {
            if ($table->service_status !== 'occupied') {
                throw ValidationException::withMessages([
                    'table' => 'Customer table occupancy is inconsistent.',
                ]);
            }
        }

        if ($type !== 'make_order') {
            return;
        }

        $timezone = $this->settings->get(
            $hotel,
            'general.timezone'
        );

        $operational = $this->schedule->isOperational(
            $outlet,
            CarbonImmutable::now($timezone)
        );

        if (
            ! $operational ||
            ! $outlet->isActive() ||
            ! $table->isActive() ||
            ! $outlet->dine_in_enabled ||
            ! $outlet->qr_ordering_enabled ||
            ! $table->qr_ordering_enabled ||
            ! $this->settings->get(
                $hotel,
                'restaurant.qr_ordering_enabled'
            )
        ) {
            throw ValidationException::withMessages([
                'outlet' => 'Restaurant service is currently unavailable.',
            ]);
        }

        if ($table->service_area_id) {
            $area = $table->serviceArea;

            if (
                ! $area ||
                $area->status !== 'active' ||
                (int) $area->outlet_id !== (int) $outlet->id
            ) {
                throw ValidationException::withMessages([
                    'table' => 'The table service area is unavailable.',
                ]);
            }
        }
    }
}
