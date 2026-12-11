<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Models\User;
use App\Modules\Bar\Contracts\BarInventoryGateway;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Enums\BeverageFulfillmentMethod;
use App\Modules\Bar\Policies\BarTicketAuthorization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BarItemPreparationService
{
    use SynchronizesBarTicketStatus;

    public function __construct(
        private BarProfileService $profiles,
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
        int $targetQuantity,
        bool $stockOnly = false
    ): BarTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $ticket, $item, $actor, $targetQuantity, $stockOnly
        ) {
            [$profile, $ticket] =
                $this->profiles->lockTicket(
                    $hotel, $outlet, $profile, $ticket
                );

            $this->authorization->authorize(
                $actor,
                $hotel,
                $outlet,
                $profile,
                'bar.tickets.ready',
                ['bar_manager', 'bartender', 'barista'],
                $ticket
            );

            $item = $ticket->items()
                ->lockForUpdate()
                ->findOrFail($item->id);

            $method = BeverageFulfillmentMethod::tryFrom($item->fulfillment_method ?? '');
            abort_unless($method, 422, 'Authoritative beverage classification is required.');

            abort_if($stockOnly && $method !== BeverageFulfillmentMethod::DirectStock, 422);

            if (
                $targetQuantity > 0 &&
                $targetQuantity === $item->ready_quantity
            ) {
                return $ticket->load('items');
            }

            abort_unless(
                $profile->canContinuePreparation() &&
                in_array($ticket->status, [
                    'accepted',
                    'preparing',
                    'partially_ready',
                ], true),
                422
            );

            $this->orders->ensureCanPrepare($ticket);

            $increment = $targetQuantity
                - $item->ready_quantity;

            abort_unless($method === BeverageFulfillmentMethod::DirectStock || $item->preparation_started_at !== null, 422);

            if ($method === BeverageFulfillmentMethod::DirectStock && $item->status === 'pending') {
                $item->status = 'preparing';
            }

            if (! $this->rules->canMarkReady(
                $item,
                $increment
            )) {
                throw ValidationException::withMessages([
                    'quantity' => 'Invalid ready quantity.',
                ]);
            }

            $operationId = (string) Str::ulid();

            if (app()->bound(BarInventoryGateway::class)) {
                $inventory = app(BarInventoryGateway::class);
                $inventory->ensureAvailable($item, $increment);
                $inventory->requestConsumption($item, $increment, $operationId);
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

            BarAudit::ticket($ticket, 'item_quantity_ready', $actor, [
                'item_public_id' => $item->public_id,
                'fulfillment_method' => $method->value,
                'additional_ready_quantity' => $increment,
                'total_ready_quantity' => $targetQuantity,
            ], previousStatus: $previous, operationId: $operationId);

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }
}
