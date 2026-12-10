<?php

namespace App\Modules\QrCode\Services;

use App\Models\Outlet;
use App\Models\OutletTable;
use App\Models\TableQrCode;

class QrAvailabilityRules
{
    public function allowsAccess(
        TableQrCode $qr,
        OutletTable $table,
        Outlet $outlet
    ): bool {
        return $qr->isActive()
            && ! $table->trashed()
            && ! $outlet->trashed()
            && $table->isActive()
            && $outlet->isActive()
            && $table->qr_ordering_enabled
            && $outlet->qr_ordering_enabled
            && $outlet->dine_in_enabled
            && in_array(
                $table->service_status,
                ['available', 'occupied', 'reserved'],
                true
            )
            && (int) $qr->outlet_table_id === (int) $table->id
            && (int) $qr->hotel_id === (int) $table->hotel_id
            && (int) $table->hotel_id === (int) $outlet->hotel_id
            && (int) $table->outlet_id === (int) $outlet->id;
    }
}
