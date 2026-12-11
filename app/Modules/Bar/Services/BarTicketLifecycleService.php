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

class BarTicketLifecycleService
{
    public function __construct(
        private BarProfileService $profiles,
        private BarTicketAuthorization $authorization,
        private BarTicketRules $rules,
        private BarTimingService $timing,
        private BarOrderGateway $orders
    ) {}

    public function accept(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket,
        User $actor,
        ?int $minutes = null
    ): BarTicket {
        return DB::transaction(function () use (
            $hotel, $outlet, $profile,
            $ticket, $actor, $minutes
        ) {
            [$profile, $ticket] = $this->profiles->lockTicket(
                $hotel, $outlet, $profile, $ticket
            );

            $this->authorization->authorize(
                $actor,
                $hotel,
                $outlet,
                $profile,
                'bar.tickets.accept',
                ['bartender', 'barista'],
                $ticket
            );

            if ($ticket->accepted_at !== null) {
                return $ticket->load('items');
            }

            $this->rules->ensureTransition(
                $ticket->status,
                'accepted'
            );

            $this->orders->ensureCanPrepare($ticket);

            $activeCount = $profile->tickets()
                ->activePreparation()
                ->count();

            if (! $profile->canAcceptTicket($activeCount)) {
                throw ValidationException::withMessages([
                    'bar' => 'Bar is unavailable or at capacity.',
                ]);
            }

            if ($profile->estimate_required && $minutes === null) {
                throw ValidationException::withMessages([
                    'preparation_minutes' => 'An estimated preparation duration is required.',
                ]);
            }

            $minutes ??= $profile->default_preparation_minutes;

            $acceptedAt = now();
            $deadline = $this->timing->estimatedReadyAt($acceptedAt, $minutes);

            $ticket->forceFill([
                'status' => 'accepted',
                'accepted_by' => $actor->id,
                'assigned_to' => $actor->id,
                'accepted_at' => $acceptedAt,
                'estimated_preparation_minutes' => $minutes,
                'original_estimate_minutes' => $minutes,
                'original_estimated_ready_at' => $deadline,
                'estimated_ready_at' => $deadline,
            ])->save();

            BarAudit::ticket($ticket, 'ticket_accepted', $actor, ['estimated_minutes' => $minutes], previousStatus: 'pending');

            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }

    public function start(
        Hotel $hotel,
        Outlet $outlet,
        BarStationProfile $profile,
        BarTicket $ticket,
        User $actor,
        ?BarTicketItem $item = null
    ): BarTicket {
        return DB::transaction(function () use ($hotel, $outlet, $profile, $ticket, $actor, $item): BarTicket {
            [$profile, $ticket] = $this->profiles->lockTicket($hotel, $outlet, $profile, $ticket);
            $this->authorization->authorize($actor, $hotel, $outlet, $profile, 'bar.tickets.start',
                ['bar_manager', 'bartender', 'barista', 'bar_assistant'], $ticket);

            $items = $ticket->items()->orderBy('id')->lockForUpdate();
            $items = $item ? collect([$items->findOrFail($item->id)]) : $items->get();
            $pending = $items->filter(fn (BarTicketItem $candidate): bool => $candidate->status === 'pending'
                && in_array($candidate->fulfillment_method, ['fresh_preparation', 'recipe_based'], true));

            if ($pending->isEmpty() && $items->contains(fn (BarTicketItem $candidate): bool => $candidate->preparation_started_at !== null)) {
                return $ticket->load('items');
            }

            abort_unless($pending->isNotEmpty() && $profile->canContinuePreparation()
                && in_array($ticket->status, ['accepted', 'preparing', 'partially_ready'], true), 422);
            $this->orders->ensureCanPrepare($ticket);

            $previous = $ticket->status;
            $timestamp = now();

            foreach ($pending as $candidate) {
                $candidate->forceFill(['status' => 'preparing', 'preparation_started_at' => $timestamp])->save();
            }

            $ticket->forceFill([
                'status' => $ticket->status === 'accepted' ? 'preparing' : $ticket->status,
                'preparation_started_at' => $ticket->preparation_started_at ?? $timestamp,
            ])->save();

            BarAudit::ticket($ticket, 'preparation_started', $actor, [
                'item_public_ids' => $pending->pluck('public_id')->values()->all(),
            ], previousStatus: $previous);
            $this->orders->synchronize($ticket);

            return $ticket->fresh()->load('items');
        });
    }
}
