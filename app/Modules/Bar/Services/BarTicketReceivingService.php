<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicket;
use App\Models\BarTicketItem;
use App\Models\Hotel;
use App\Models\Outlet;
use App\Modules\Bar\Contracts\BarOrderGateway;
use App\Modules\Bar\Enums\BeverageFulfillmentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BarTicketReceivingService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarOrderGateway $orders,
        private BarOperationalRules $rules
    ) {}

    public function receive(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        string $batchPublicId
    ): BarTicket {
        Validator::make([
            'batch_public_id' => $batchPublicId,
        ], [
            'batch_public_id' => ['required', 'ulid'],
        ])->validate();

        return DB::transaction(function () use (
            $hotel, $outlet, $profile, $batchPublicId
        ) {
            $profile = $this->profiles->lockProfile(
                $hotel, $outlet, $profile
            );

            $station = $profile
                ->preparationStation()
                ->firstOrFail();

            $existing = BarTicket::query()
                ->where(
                    'preparation_batch_public_id',
                    $batchPublicId
                )
                ->lockForUpdate()
                ->first();

            abort_if($existing && $existing->bar_station_profile_id !== $profile->id, 409);

            $batch = $this->orders->confirmedBatch(
                $hotel,
                $outlet,
                $profile,
                $batchPublicId
            );

            $batch = Validator::make($batch, [
                'batch_public_id' => ['required', 'ulid'],
                'hotel_public_id' => ['required', 'ulid'],
                'outlet_public_id' => ['required', 'ulid'],
                'station_public_id' => ['required', 'ulid'],
                'order_public_id' => ['required', 'ulid'],
                'order_number' => ['required', 'string', 'max:100'],
                'table_name' => ['nullable', 'string', 'max:150'],
                'preparation_note' => [
                    'nullable', 'string', 'max:1000',
                ],
                'items' => ['required', 'array', 'min:1', 'max:200'],
                'items.*.order_item_public_id' => [
                    'required', 'ulid', 'distinct',
                ],
                'items.*.product_name' => [
                    'required', 'string', 'max:150',
                ],
                'items.*.variant_name' => [
                    'nullable', 'string', 'max:150',
                ],
                'items.*.modifiers' => [
                    'nullable', 'array', 'max:100',
                ],
                'items.*.modifiers.*' => [
                    'required', 'string', 'max:250',
                ],
                'items.*.fulfillment_method' => ['required', Rule::enum(BeverageFulfillmentMethod::class)],
                'items.*.preparation_snapshot' => ['nullable', 'array:product_public_id,recipe_public_id,recipe_version'],
                'items.*.preparation_snapshot.product_public_id' => ['sometimes', 'required', 'ulid'],
                'items.*.preparation_snapshot.recipe_public_id' => ['sometimes', 'required', 'ulid'],
                'items.*.preparation_snapshot.recipe_version' => ['sometimes', 'required', 'string', 'max:100'],
                'items.*.quantity' => [
                    'required', 'integer', 'min:1', 'max:1000',
                ],
                'items.*.preparation_note' => [
                    'nullable', 'string', 'max:1000',
                ],
            ])->validate();

            if ($batch['batch_public_id'] !== $batchPublicId
                || $batch['hotel_public_id'] !== $hotel->public_id
                || $batch['outlet_public_id'] !== $outlet->public_id
                || $batch['station_public_id'] !== $station->public_id) {
                throw ValidationException::withMessages([
                    'batch' => 'Preparation batch scope mismatch.',
                ]);
            }

            if ($existing) {
                $items = $existing->items()->orderBy('id')->lockForUpdate()->get()->keyBy('order_item_public_id');
                abort_unless($existing->order_public_id === $batch['order_public_id']
                    && $existing->order_number === $batch['order_number']
                    && $existing->table_name_snapshot === ($batch['table_name'] ?? null)
                    && $existing->preparation_note === ($batch['preparation_note'] ?? null)
                    && $items->count() === count($batch['items']), 409);

                $classified = [];
                foreach ($batch['items'] as $data) {
                    $item = $items->get($data['order_item_public_id']);
                    abort_unless($item && $item->quantity === (int) $data['quantity']
                        && $item->product_name_snapshot === $data['product_name']
                        && $item->variant_name_snapshot === ($data['variant_name'] ?? null)
                        && $item->modifiers_snapshot === ($data['modifiers'] ?? [])
                        && $item->preparation_note === ($data['preparation_note'] ?? null)
                        && ($item->fulfillment_method === null || ($item->fulfillment_method === $data['fulfillment_method']
                            && $item->preparation_snapshot == ($data['preparation_snapshot'] ?? null))), 409);

                    if ($item->fulfillment_method === null) {
                        $item->forceFill([
                            'fulfillment_method' => $data['fulfillment_method'],
                            'preparation_snapshot' => $data['preparation_snapshot'] ?? null,
                        ])->save();
                        $classified[] = $item->public_id;
                    }
                }

                if ($classified !== []) {
                    BarAudit::ticket($existing, 'legacy_items_classified', details: ['item_public_ids' => $classified]);
                }

                return $existing->load('items');
            }

            if (
                ! $profile->isActive() ||
                $station->status !== 'active' ||
                ! array_key_exists($station->type, config('outlets.station_types', [])) ||
                ! $this->rules->supportsStationType(
                    $station->type
                )
            ) {
                throw ValidationException::withMessages([
                    'bar' => 'Preparation station requires reconciliation.',
                ]);
            }

            abort_if(BarTicketItem::query()->whereIn('order_item_public_id', array_column($batch['items'], 'order_item_public_id'))->exists(), 409,
                'An order item is already linked to a beverage ticket.');

            $ticket = new BarTicket;

            $ticket->forceFill([
                'bar_station_profile_id' => $profile->id,
                'order_public_id' => $batch['order_public_id'],
                'preparation_batch_public_id' => $batchPublicId,
                'order_number' => $batch['order_number'],
                'table_name_snapshot' => $batch['table_name'] ?? null,
                'preparation_note' => $batch['preparation_note'] ?? null,
                'status' => 'pending',
                'priority' => 'normal',
                'received_at' => now(),
            ])->save();

            foreach ($batch['items'] as $data) {
                $item = new BarTicketItem;

                $item->forceFill([
                    'bar_ticket_id' => $ticket->id,
                    'order_item_public_id' => $data['order_item_public_id'],
                    'product_name_snapshot' => $data['product_name'],
                    'variant_name_snapshot' => $data['variant_name'] ?? null,
                    'modifiers_snapshot' => $data['modifiers'] ?? [],
                    'quantity' => $data['quantity'],
                    'fulfillment_method' => $data['fulfillment_method'],
                    'preparation_snapshot' => $data['preparation_snapshot'] ?? null,
                    'ready_quantity' => 0,
                    'collected_quantity' => 0,
                    'cancelled_quantity' => 0,
                    'status' => 'pending',
                    'preparation_note' => $data['preparation_note'] ?? null,
                ])->save();
            }

            BarAudit::ticket($ticket, 'ticket_received');

            return $ticket->load('items');
        });
    }
}
