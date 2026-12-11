<?php

namespace App\Modules\Bar\Contracts;

use App\Models\BarTicket;
use App\Models\User;

interface BarOrderResolutionGateway
{
    /**
     * Lock and approve the exact cumulative cancellation targets, keyed by order item ULID.
     * Bind the operation ID to the authoritative amendment. Reject collected or served
     * quantities and participate in the caller's database transaction.
     *
     * @param  array<string, int>  $targets
     */
    public function authorizeCancellation(BarTicket $ticket, User $actor, string $operationId, array $targets, string $reason): void;

    /** Record rejection with Order Management in the caller's transaction. */
    public function reject(BarTicket $ticket, User $actor, string $reason): void;
}
