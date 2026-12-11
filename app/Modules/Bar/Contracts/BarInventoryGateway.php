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
     * Actual stock posting belongs to Inventory Management.
     */
    public function requestConsumption(
        BarTicketItem $item,
        int $quantity,
        string $operationId
    ): void;

    /**
     * Submit an idempotent beverage waste request.
     *
     * Waste must not automatically restore consumed stock.
     */
    public function requestWaste(
        BarTicketItem $item,
        int $quantity,
        string $operationId,
        string $reason
    ): void;
}
