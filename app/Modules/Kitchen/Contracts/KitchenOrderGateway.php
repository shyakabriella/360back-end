<?php

namespace App\Modules\Kitchen\Contracts;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Outlet;
use App\Models\User;

interface KitchenOrderGateway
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
        KitchenStationProfile $profile,
        string $batchPublicId
    ): array;

    /**
     * Revalidate order eligibility before starting
     * or accepting preparation.
     */
    public function ensureCanPrepare(
        KitchenTicket $ticket
    ): void;

    /**
     * Synchronize preparation quantities and timestamps
     * with the authoritative Order Management records.
     *
     * Must participate in the caller's transaction.
     */
    public function synchronize(
        KitchenTicket $ticket
    ): void;

    /**
     * Verify the responsible waiter and collection rights.
     */
    public function canCollect(
        User $waiter,
        KitchenTicket $ticket,
        KitchenTicketItem $item
    ): bool;
}
