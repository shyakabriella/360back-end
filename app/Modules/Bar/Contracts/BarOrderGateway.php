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
     * order state and item ownership. Return hotel_public_id,
     * outlet_public_id and station_public_id with the snapshot.
     *
     * For an already imported batch, return the authoritative confirmed
     * snapshot even after the batch progresses. Revisions that change the
     * snapshot require explicit reconciliation.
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
     * Must participate in the caller's transaction. Use Bar as the
     * preparation writer for bar/coffee batches. Order owns served and
     * financial state. Treat readiness, disposition and collection as
     * separate cumulative facts and identify the matching Bar audit op.
     */
    public function synchronize(
        BarTicket $ticket
    ): void;

    /**
     * Verify scoped order/item ownership and current waiter responsibility.
     * When called in a transaction, retain the order/session authorization
     * locks through collection and synchronization.
     */
    public function canCollect(
        User $waiter,
        BarTicket $ticket,
        BarTicketItem $item
    ): bool;
}
