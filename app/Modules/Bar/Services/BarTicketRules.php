<?php

namespace App\Modules\Bar\Services;

use App\Models\BarTicketItem;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class BarTicketRules
{
    public function canTransition(
        string $current,
        string $next
    ): bool {
        $transitions = [
            'pending' => [
                'accepted',
                'rejected',
                'cancelled',
            ],
            'accepted' => [
                'preparing',
                'cancelled',
            ],
            'preparing' => [
                'partially_ready',
                'ready',
                'cancelled',
            ],
            'partially_ready' => [
                'ready',
                'collected',
            ],
            'ready' => [
                'collected',
            ],
            'collected' => [],
            'cancelled' => [],
            'rejected' => [],
        ];

        if (
            ! array_key_exists($current, $transitions) ||
            ! array_key_exists($next, $transitions)
        ) {
            return false;
        }

        return $current === $next
            || in_array(
                $next,
                $transitions[$current],
                true
            );
    }

    public function ensureTransition(
        string $current,
        string $next
    ): void {
        if (! $this->canTransition($current, $next)) {
            throw ValidationException::withMessages([
                'status' => 'Invalid bar ticket transition.',
            ]);
        }
    }

    public function validQuantities(
        int $quantity,
        int $ready,
        int $collected,
        int $cancelled
    ): bool {
        return $quantity > 0
            && $ready >= 0
            && $collected >= 0
            && $cancelled >= 0
            && $cancelled <= $quantity
            && $ready <= ($quantity - $cancelled)
            && $collected <= $ready;
    }

    public function canMarkReady(
        BarTicketItem $item,
        int $quantity
    ): bool {
        return $this->validQuantities(
            $item->quantity,
            $item->effectiveReadyQuantity(),
            $item->collected_quantity,
            $item->cancelled_quantity
        )
            && $quantity > 0
            && in_array(
                $item->status,
                ['preparing', 'partially_ready'],
                true
            )
            && $quantity <=
                $item->remainingPreparationQuantity();
    }

    public function canCollect(
        BarTicketItem $item,
        int $quantity
    ): bool {
        return $this->validQuantities(
            $item->quantity,
            $item->effectiveReadyQuantity(),
            $item->collected_quantity,
            $item->cancelled_quantity
        )
            && $quantity > 0
            && in_array(
                $item->status,
                ['partially_ready', 'ready'],
                true
            )
            && $quantity <=
                $item->availableCollectionQuantity();
    }

    public function itemStatus(
        BarTicketItem $item
    ): string {
        if (! $this->validQuantities(
            $item->quantity,
            $item->effectiveReadyQuantity(),
            $item->collected_quantity,
            $item->cancelled_quantity
        )) {
            throw ValidationException::withMessages([
                'quantity' => 'Inconsistent preparation quantities.',
            ]);
        }

        $required = $item->quantity
            - $item->cancelled_quantity;

        if ($required === 0) {
            return 'cancelled';
        }

        if ($item->collected_quantity === $required) {
            return 'collected';
        }

        if ($item->effectiveReadyQuantity() === $required) {
            return 'ready';
        }

        if ($item->effectiveReadyQuantity() > 0) {
            return 'partially_ready';
        }

        return $item->status === 'pending' ? 'pending' : 'preparing';
    }

    public function aggregateStatus(
        Collection $items
    ): string {
        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Bar ticket has no items.',
            ]);
        }

        $required = 0;
        $ready = 0;
        $collected = 0;

        foreach ($items as $item) {
            $this->itemStatus($item);

            $required += $item->quantity
                - $item->cancelled_quantity;

            $ready += $item->effectiveReadyQuantity();

            $collected += $item->collected_quantity;
        }

        return match (true) {
            $required === 0 => 'cancelled',
            $collected === $required => 'collected',
            $ready === $required => 'ready',
            $ready > 0 => 'partially_ready',
            default => 'preparing',
        };
    }
}
