<?php

namespace App\Modules\Kitchen\Services;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Kitchen\Contracts\KitchenOrderGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class KitchenCollectionService
{
    public function __construct(
        private KitchenTicketLifecycleService $lifecycle,
        private KitchenItemPreparationService $preparation,
        private KitchenTicketRules $rules,
        private KitchenOrderGateway $orders
    ) {}

    public function collect(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        KitchenTicket $ticket,
        KitchenTicketItem $item,
        User $waiter,
        int $targetQuantity
    ): KitchenTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $ticket, $item, $waiter, $targetQuantity
        ) {
            [$profile, $ticket] =
                $this->lifecycle->lockTicket(
                    $hotel, $outlet, $profile, $ticket
                );

            $item = $ticket->items()
                ->lockForUpdate()
                ->findOrFail($item->id);

            abort_unless(
                $waiter->fresh()?->isActive(),
                403
            );

            Gate::forUser($waiter)->authorize(
                'kitchen.tickets.collect',
                [$hotel, $outlet]
            );

            abort_unless(
                $this->orders->canCollect(
                    $waiter, $ticket, $item
                ),
                403
            );

            if (
                $targetQuantity > 0 &&
                $targetQuantity === $item->collected_quantity
            ) {
                return $ticket->load('items');
            }

            abort_unless(
                in_array($ticket->status, [
                    'partially_ready',
                    'ready',
                ], true),
                422
            );

            $increment = $targetQuantity
                - $item->collected_quantity;

            if (! $this->rules->canCollect(
                $item,
                $increment
            )) {
                throw ValidationException::withMessages([
                    'quantity' => 'Invalid food collection quantity.',
                ]);
            }

            $previous = $ticket->status;

            $item->collected_quantity = $targetQuantity;

            $item->status = $this->rules->itemStatus(
                $item
            );

            if ($item->status === 'collected') {
                $item->collected_at ??= now();
            }

            $item->save();

            $this->preparation->refreshStatus(
                $ticket
            );

            if ($ticket->status === 'collected') {
                $ticket->forceFill([
                    'collected_by' => $waiter->id,
                ])->save();
            }

            $ticket->histories()->create([
                'performed_by' => $waiter->id,
                'actor_type' => 'staff',
                'event' => 'item_quantity_collected',
                'previous_status' => $previous,
                'new_status' => $ticket->status,
                'details' => [
                    'item_public_id' => $item->public_id,
                    'additional_collected_quantity' => $increment,
                    'total_collected_quantity' => $targetQuantity,
                ],
            ]);

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }
}
