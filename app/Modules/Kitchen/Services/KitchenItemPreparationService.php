<?php

namespace App\Modules\Kitchen\Services;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Kitchen\Contracts\KitchenOrderGateway;
use App\Modules\Kitchen\Policies\KitchenTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KitchenItemPreparationService
{
    public function __construct(
        private KitchenTicketLifecycleService $lifecycle,
        private KitchenTicketAuthorization $authorization,
        private KitchenTicketRules $rules,
        private KitchenOrderGateway $orders
    ) {}

    public function markReady(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        KitchenTicket $ticket,
        KitchenTicketItem $item,
        User $actor,
        int $targetQuantity
    ): KitchenTicket {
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
                'kitchen.tickets.ready',
                ['head_chef', 'chef']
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
        KitchenTicket $ticket
    ): void {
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
