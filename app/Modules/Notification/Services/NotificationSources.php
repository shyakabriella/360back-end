<?php

namespace App\Modules\Notification\Services;

use App\Models\BarTicket;
use App\Models\BarTicketHistory;
use App\Models\CustomerServiceRequest;
use App\Models\CustomerServiceRequestHistory;
use App\Models\CustomerSession;
use App\Models\CustomerSessionHistory;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketHistory;
use App\Models\WaiterAssignmentHistory;
use App\Models\WaiterRequestAssignment;
use App\Models\WaiterSessionAssignment;
use App\Modules\Notification\Jobs\ProcessNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class NotificationSources
{
    public const HISTORIES = [
        'service_request' => CustomerServiceRequestHistory::class,
        'customer_session' => CustomerSessionHistory::class,
        'waiter_assignment' => WaiterAssignmentHistory::class,
        'kitchen' => KitchenTicketHistory::class,
        'bar' => BarTicketHistory::class,
    ];

    public const CATEGORIES = [
        'service_request', 'customer_session', 'waiter_assignment', 'order', 'kitchen', 'bar',
        'payment_request', 'escalation', 'management', 'system',
    ];

    private const EVENTS = [
        'service_request' => [
            'request_created' => ['waiter', 'A customer is requesting assistance.'],
            'request_acknowledged' => ['requester', 'Your service request was acknowledged.'],
            'request_in_progress' => ['requester', 'Your service request is in progress.'],
            'request_completed' => ['requester', 'Your service request was completed.'],
            'request_cancelled' => ['requester', 'Your service request was cancelled.'],
            'request_withdrawn' => ['waiter', 'A service request was withdrawn.'],
            'request_rejected' => ['requester', 'Your service request was declined.'],
            'request_escalated' => ['supervisor', 'A service request requires attention.'],
            'priority_changed' => ['waiter', 'A service request priority changed.'],
        ],
        'customer_session' => [
            'session_requested' => ['session_supervisor', 'A customer session is awaiting approval.'],
            'session_approved' => ['host', 'Your customer session was approved.'],
            'payment_requested' => ['payment', 'Payment was requested for a customer session.'],
            'session_rejected' => ['none', 'A customer session was declined.'],
            'session_completed' => ['none', 'A customer session was completed.'],
            'session_cancelled' => ['none', 'A customer session was cancelled.'],
            'session_expired' => ['none', 'A customer session expired.'],
        ],
        'waiter_assignment' => [
            'session_assigned' => ['assigned_waiter', 'A customer session was assigned to you.'],
            'session_transferred' => ['assigned_waiter', 'A customer session was handed over to you.'],
            'service_request_assigned' => ['assigned_waiter', 'A service request was assigned to you.'],
            'request_transferred' => ['assigned_waiter', 'A service request was handed over to you.'],
        ],
        'kitchen' => [
            'ticket_received' => ['station', 'A new kitchen ticket has been received.'],
            'ticket_accepted' => ['station', 'A kitchen ticket was accepted.'],
            'preparation_started' => ['station', 'Food preparation has started.'],
            'item_quantity_ready' => ['collection', 'Food is ready for collection.'],
            'item_quantity_collected' => ['none', 'Food was collected.'],
        ],
        'bar' => [
            'ticket_received' => ['station', 'A new bar ticket has been received.'],
            'ticket_accepted' => ['station', 'A bar ticket was accepted.'],
            'preparation_started' => ['station', 'Beverage preparation has started.'],
            'item_quantity_ready' => ['collection', 'A beverage is ready for collection.'],
            'ticket_delayed' => ['station_supervisor', 'Beverage preparation requires attention.'],
            'ticket_assigned' => ['station', 'A bar ticket was assigned.'],
            'ticket_transferred' => ['station', 'A bar ticket was transferred.'],
            'ticket_cancelled' => ['collection', 'A bar ticket was cancelled.'],
            'ticket_rejected' => ['collection', 'A bar ticket was declined.'],
            'item_quantity_collected' => ['none', 'A beverage was collected.'],
        ],
        'order' => [
            'order_submitted' => ['waiter', 'A new order has been received.'],
            'order_confirmed' => ['order_customer', 'Your order was confirmed.'],
            'order_rejected' => ['order_customer', 'Your order was declined.'],
            'order_cancellation_approved' => ['order_customer', 'An order cancellation was approved.'],
            'order_cancelled' => ['order_customer', 'Your order was cancelled.'],
            'order_amendment_approved' => ['order_customer', 'Your order was updated.'],
            'order_ready' => ['order_customer', 'Your order is ready.'],
        ],
    ];

    public function append(string $source, int $historyId, string $event): void
    {
        if (! isset(self::EVENTS[$source][$event]) || ! Schema::hasTable('notification_outbox')) {
            return;
        }

        DB::table('notification_outbox')->upsert([
            'source' => $source,
            'history_id' => $historyId,
            'available_at' => now(),
        ], ['source', 'history_id'], ['history_id']);

        $connection = config('operational_notifications.queue_connection') ?: config('queue.default');
        if (config('queue.connections.'.$connection.'.driver') === 'sync') {
            return;
        }

        DB::afterCommit(function () use ($source, $historyId): void {
            try {
                $id = DB::table('notification_outbox')->where(['source' => $source, 'history_id' => $historyId])
                    ->whereNull('processed_at')->value('id');
                if ($id !== null) {
                    ProcessNotification::dispatch($id, true);
                }
            } catch (Throwable) {
                Log::warning('Notification dispatch deferred to outbox recovery.');
            }
        });
    }

    public function reconcile(string $source, int $limit): void
    {
        $table = $source === 'order'
            ? 'order_histories'
            : (new (self::HISTORIES[$source]))->getTable();

        if (! Schema::hasTable($table)) {
            return;
        }

        $rows = DB::table($table.' as history')
            ->whereIn('history.event', array_keys(self::EVENTS[$source]))
            ->where('history.created_at', '>=', now()->subDay())
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('notification_outbox as outbox')
                ->where('outbox.source', $source)->whereColumn('outbox.history_id', 'history.id'))
            ->orderBy('history.id')->limit($limit)->get(['history.id', 'history.event']);

        foreach ($rows as $history) {
            $this->append($source, $history->id, $history->event);
        }
    }

    /** @return array<string, mixed>|null */
    public function notification(object $entry): ?array
    {
        $history = $entry->source === 'order'
            ? DB::table('order_histories')->find($entry->history_id)
            : self::HISTORIES[$entry->source]::query()->find($entry->history_id);
        $event = $history?->event;
        [$audience, $message] = self::EVENTS[$entry->source][$event] ?? [null, null];

        if ($audience === null) {
            return null;
        }

        $subject = match ($entry->source) {
            'service_request' => $history->customerServiceRequest,
            'customer_session' => $history->customerSession,
            'waiter_assignment' => $this->waiterAssignment($history),
            'kitchen' => $history->kitchenTicket,
            'bar' => $history->barTicket,
            'order' => DB::table('orders')->find($history->order_id),
        };

        if ($subject === null) {
            return null;
        }

        $context = $this->context($entry->source, $subject);
        if ($context === null) {
            return null;
        }

        $category = match (true) {
            in_array($event, ['request_escalated', 'ticket_delayed'], true) => 'escalation',
            $event === 'payment_requested', ($subject->request_type ?? null) === 'request_payment' => 'payment_request',
            default => $entry->source,
        };
        $priority = $category === 'escalation' ? 'urgent' : ($subject->priority ?? 'normal');

        return [
            'hotel_id' => $context['hotel_id'],
            'outlet_id' => $context['outlet_id'],
            'customer_session_id' => $context['session']?->id,
            'subject_public_id' => $subject->public_id,
            'category' => $category,
            'type' => $event === 'item_quantity_ready' && $history->new_status === 'ready' ? 'ticket_ready' : $event,
            'priority' => in_array($priority, ['low', 'normal', 'high', 'urgent'], true) ? $priority : 'normal',
            'audience' => $audience,
            'title' => match ($category) {
                'service_request' => 'Service request',
                'payment_request' => 'Payment request',
                'customer_session' => 'Customer session',
                'waiter_assignment' => 'Waiter assignment',
                'order' => 'Order update',
                'kitchen' => 'Kitchen update',
                'bar' => 'Bar update',
                'escalation' => 'Operational escalation',
                default => 'Notification',
            },
            'message' => $message,
            'actionable' => in_array($event, ['request_created', 'priority_changed', 'request_escalated', 'session_requested', 'payment_requested', 'ticket_received', 'ticket_delayed'], true),
            'created_at' => $history->created_at,
            'expires_at' => Carbon::parse($history->created_at)->addMinutes(30),
        ];
    }

    public function subject(string $source, string $publicId): ?object
    {
        $model = match ($source) {
            'service_request' => CustomerServiceRequest::class,
            'customer_session' => CustomerSession::class,
            'kitchen' => KitchenTicket::class,
            'bar' => BarTicket::class,
            default => null,
        };

        if ($model !== null) {
            return $model::query()->where('public_id', $publicId)->first();
        }

        return match ($source) {
            'waiter_assignment' => WaiterSessionAssignment::where('public_id', $publicId)->first()
                ?? WaiterRequestAssignment::where('public_id', $publicId)->first(),
            'order' => DB::table('orders')->where('public_id', $publicId)->first(),
            default => null,
        };
    }

    /** @return array{hotel_id:int, outlet_id:int, session:?CustomerSession, profile:?Model, order_participant_id:?int}|null */
    public function context(string $source, object $subject): ?array
    {
        if (in_array($source, ['kitchen', 'bar'], true)) {
            $profile = $source === 'kitchen' ? $subject->kitchenStationProfile : $subject->barStationProfile;
            $station = $profile?->preparationStation;
            if ($station === null) {
                return null;
            }

            $order = Schema::hasTable('orders')
                ? DB::table('orders')->where('public_id', $subject->order_public_id)
                    ->where('hotel_id', $station->hotel_id)->where('outlet_id', $station->outlet_id)
                    ->first(['customer_session_id', 'customer_session_participant_id'])
                : null;
            $session = $order ? CustomerSession::query()->where('hotel_id', $station->hotel_id)
                ->where('outlet_id', $station->outlet_id)->find($order->customer_session_id) : null;

            return ['hotel_id' => (int) $station->hotel_id, 'outlet_id' => (int) $station->outlet_id,
                'session' => $session, 'profile' => $profile, 'order_participant_id' => $order?->customer_session_participant_id];
        }

        $session = match ($source) {
            'customer_session' => $subject,
            'order' => CustomerSession::query()->where('hotel_id', $subject->hotel_id)
                ->where('outlet_id', $subject->outlet_id)->find($subject->customer_session_id),
            default => $subject->customerSession,
        };

        return $session ? ['hotel_id' => (int) $session->hotel_id, 'outlet_id' => (int) $session->outlet_id,
            'session' => $session, 'profile' => null, 'order_participant_id' => null] : null;
    }

    private function waiterAssignment(WaiterAssignmentHistory $history): ?Model
    {
        $model = match ($history->subject_type) {
            'session_assignment' => WaiterSessionAssignment::class,
            'request_assignment' => WaiterRequestAssignment::class,
            default => null,
        };

        return $model ? $model::query()->where('public_id', $history->subject_public_id)
            ->where('outlet_id', $history->outlet_id)
            ->whereHas('customerSession', fn ($query) => $query->where('hotel_id', $history->hotel_id))
            ->first() : null;
    }
}
