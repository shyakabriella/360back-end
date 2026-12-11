<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BarItemPreparationService
{
    public function __construct(
        private BarTicketLifecycleService $lifecycle,
        private BarTicketAuthorization $authorization,
        private BarTicketRules $rules,
        private BarOrderGateway $orders
    ) {}

    public function markReady(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket,
        BarTicketItem $item,
        User $actor,
        int $targetQuantity
    ): BarTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $ticket, $item, $actor, $targetQuantity
        ) {
            [$profile, $ticket] =
                $this->lifecycle->lockTicket(
                    $hotel, $outlet, $profile, $ticket
                );

            $this->authorization->authorize(
                $actor,
                $hotel,
                $outlet,
                $profile,
                'bar.tickets.ready',
                ['bar_manager', 'bartender', 'barista']
            );

            $item = $ticket->items()
                ->lockForUpdate()
                ->findOrFail($item->id);

            if (
                $targetQuantity > 0 &&
                $targetQuantity === $item->ready_quantity
            ) {
                return $ticket->load('items');
            }

            abort_unless(
                $profile->canContinuePreparation() &&
                in_array($ticket->status, [
                    'preparing',
                    'partially_ready',
                ], true),
                422
            );

            $this->orders->ensureCanPrepare($ticket);

            $increment = $targetQuantity
                - $item->ready_quantity;

            if (! $this->rules->canMarkReady(
                $item,
                $increment
            )) {
                throw ValidationException::withMessages([
                    'quantity' => 'Invalid ready quantity.',
                ]);
            }

            $previous = $ticket->status;

            $item->ready_quantity = $targetQuantity;

            $item->status = $this->rules->itemStatus(
                $item
            );

            if ($item->status === 'ready') {
                $item->ready_at ??= now();
            }

            $item->save();

            $this->refreshStatus($ticket);

            $ticket->histories()->create([
                'performed_by' => $actor->id,
                'actor_type' => 'staff',
                'event' => 'item_quantity_ready',
                'previous_status' => $previous,
                'new_status' => $ticket->status,
                'details' => [
                    'item_public_id' => $item->public_id,
                    'additional_ready_quantity' => $increment,
                    'total_ready_quantity' => $targetQuantity,
                ],
            ]);

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }

    public function refreshStatus(
        BarTicket $ticket
    ): void {

        if (DB::transactionLevel() < 1) {
            throw new \LogicException(
                'Bar status synchronization requires a transaction.'
            );
        }

        $items = $ticket->items()
            ->lockForUpdate()
            ->get();

        $next = $this->rules->aggregateStatus(
            $items
        );

        $this->rules->ensureTransition(
            $ticket->status,
            $next
        );

        $ticket->status = $next;

        if (in_array($next, ['ready', 'collected'], true)) {
            $ticket->ready_at ??= now();
        }

        if ($next === 'collected') {
            $ticket->collected_at ??= now();
        }

        $ticket->save();
    }
}
