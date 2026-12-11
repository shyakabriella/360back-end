<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarOrderGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BarCollectionService
{
    use SynchronizesBarTicketStatus;

    public function __construct(
        private BarProfileService $profiles,
        private BarTicketRules $rules,
        private BarOrderGateway $orders
    ) {}

    public function collect(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket,
        BarTicketItem $item,
        User $waiter,
        int $targetQuantity
    ): BarTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $ticket, $item, $waiter, $targetQuantity
        ) {
            [$profile, $ticket] =
                $this->profiles->lockTicket(
                    $hotel, $outlet, $profile, $ticket
                );

            $item = $ticket->items()
                ->lockForUpdate()
                ->findOrFail($item->id);

            abort_unless($outlet->fresh()?->isActive() && $profile->isActive(), 422);
            $waiter = User::query()->lockForUpdate()->find($waiter->id);
            abort_unless(
                $waiter?->isActive(),
                403
            );

            Gate::forUser($waiter)->authorize(
                'bar.tickets.collect',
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
                    'quantity' => 'Invalid beverage collection quantity.',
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

            $this->refreshStatus(
                $ticket
            );

            if ($ticket->status === 'collected') {
                $ticket->forceFill([
                    'collected_by' => $waiter->id,
                ])->save();
            }

            BarAudit::ticket($ticket, 'item_quantity_collected', $waiter, [
                'item_public_id' => $item->public_id,
                'additional_collected_quantity' => $increment,
                'total_collected_quantity' => $targetQuantity,
            ], previousStatus: $previous);

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }
}
