<?php

namespace App\Modules\Kitchen\Services;

use App\Models\Hotel;
use App\Models\KitchenStationProfile;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\Outlet;
use App\Modules\Kitchen\Contracts\KitchenOrderGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class KitchenTicketReceivingService
{
    public function __construct(
        private KitchenProfileService $profiles,
        private KitchenOrderGateway $orders,
        private KitchenOperationalRules $rules
    ) {}

    public function receive(
        Hotel $hotel,
        Outlet $outlet,
        KitchenStationProfile $profile,
        string $batchPublicId
    ): KitchenTicket {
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

            $batch = $this->orders->confirmedBatch(
                $hotel,
                $outlet,
                $profile,
                $batchPublicId
            );

            $batch = Validator::make($batch, [
                'batch_public_id' => ['required', 'ulid'],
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
                'items.*.quantity' => [
                    'required', 'integer', 'min:1', 'max:1000',
                ],
                'items.*.preparation_note' => [
                    'nullable', 'string', 'max:1000',
                ],
            ])->validate();

            if ($batch['batch_public_id'] !== $batchPublicId) {
                throw ValidationException::withMessages([
                    'batch' => 'Preparation batch mismatch.',
                ]);
            }

            $existing = KitchenTicket::query()
                ->where(
                    'preparation_batch_public_id',
                    $batchPublicId
                )
                ->lockForUpdate()
                ->first();

            if ($existing) {
                abort_unless(
                    (int) $existing->kitchen_station_profile_id
                        === (int) $profile->id &&
                    $existing->order_public_id
                        === $batch['order_public_id'],
                    409
                );

                return $existing->load('items');
            }

            if (
                ! $profile->isActive() ||
                $station->status !== 'active' ||
                ! $this->rules->supportsStationType(
                    $station->type
                )
            ) {
                throw ValidationException::withMessages([
                    'kitchen' => 'Preparation station requires reconciliation.',
                ]);
            }

            $ticket = new KitchenTicket;

            $ticket->forceFill([
                'kitchen_station_profile_id' => $profile->id,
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
                $item = new KitchenTicketItem;

                $item->forceFill([
                    'kitchen_ticket_id' => $ticket->id,
                    'order_item_public_id' => $data['order_item_public_id'],
                    'product_name_snapshot' => $data['product_name'],
                    'variant_name_snapshot' => $data['variant_name'] ?? null,
                    'modifiers_snapshot' => $data['modifiers'] ?? [],
                    'quantity' => $data['quantity'],
                    'ready_quantity' => 0,
                    'collected_quantity' => 0,
                    'cancelled_quantity' => 0,
                    'status' => 'pending',
                    'preparation_note' => $data['preparation_note'] ?? null,
                ])->save();
            }

            $ticket->histories()->create([
                'actor_type' => 'system',
                'event' => 'ticket_received',
                'new_status' => 'pending',
            ]);

            return $ticket->load('items');
        });
    }
}
