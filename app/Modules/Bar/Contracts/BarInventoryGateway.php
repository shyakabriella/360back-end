<?php

namespace App\Modules\Bar\Contracts;

use App\Models\BarTicketItem;

interface BarInventoryGateway
{
    /**
     * Verify authoritative stock availability.
     *
     * This operation must not deduct inventory.
     */
    public function ensureAvailable(
        BarTicketItem $item,
        int $quantity
    ): void;

    /**
     * Submit an idempotent consumption request.
     *
     * Persist the request transactionally against the operation ID.
     * Stage remote posting through a durable inventory outbox. Resolve
     * the product or recipe and units from authoritative inventory data.
     */
    public function requestConsumption(
        BarTicketItem $item,
        int $quantity,
        string $operationId
    ): void;

    /**
     * Submit an idempotent beverage waste request.
     *
     * Persist the request in the caller's transaction. The operation ID
     * identifies one physical loss and must deduplicate remote posting.
     */
    public function requestWaste(
        BarTicketItem $item,
        int $quantity,
        string $operationId,
        string $reason
    ): void;
}
