<?php

namespace App\Modules\Bar\Contracts;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;

interface BarOrderGateway
{
    /**
     * Return an authoritative confirmed preparation batch.
     *
     * Verify tenant, outlet, preparation station,
     * order state and item ownership.
     *
     * Throw an exception for an invalid batch.
     */
    public function confirmedBatch(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        string $batchPublicId
    ): array;

    /**
     * Revalidate order eligibility before starting
     * or accepting preparation.
     */
    public function ensureCanPrepare(
        BarTicket $ticket
    ): void;

    /**
     * Synchronize preparation quantities and timestamps
     * with the authoritative Order Management records.
     *
     * Must participate in the caller's transaction.
     */
    public function synchronize(
        BarTicket $ticket
    ): void;

    /**
     * Verify the responsible waiter and collection rights.
     */
    public function canCollect(
        User $waiter,
        BarTicket $ticket,
        BarTicketItem $item
    ): bool;
}
