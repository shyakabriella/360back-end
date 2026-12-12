<?php

namespace App\Modules\ServiceTime\Services;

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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class OperationalSources
{
    public const HISTORIES = [
        'service_request' => CustomerServiceRequestHistory::class,
        'customer_session' => CustomerSessionHistory::class,
        'waiter_assignment' => WaiterAssignmentHistory::class,
        'kitchen' => KitchenTicketHistory::class,
        'bar' => BarTicketHistory::class,
    ];

    public const TYPES = [
        'request_response', 'request_wait', 'request_acknowledged_to_start', 'request_processing',
        'request_resolution', 'request_escalation', 'request_assignment_wait',
        'session_activation', 'session_duration', 'payment_request_to_session_close', 'session_assignment_wait',
        'waiter_request_coverage', 'waiter_session_coverage',
        'ticket_acceptance', 'ticket_queue', 'ticket_preparation', 'ticket_first_ready', 'ticket_readiness',
        'ticket_collection', 'ticket_accepted_to_ready', 'item_preparation', 'item_readiness', 'item_collection',
        'item_first_ready', 'item_first_collection', 'ticket_ready_to_first_collection',
    ];

    public function histories(string $source): Builder
    {
        $table = (new (self::HISTORIES[$source]))->getTable();
        $query = DB::table($table.' as evidence');
        if ($source === 'waiter_assignment') {
            return $query->select('evidence.*', 'evidence.hotel_id as scope_hotel', 'evidence.outlet_id as scope_outlet');
        }

        if (in_array($source, ['kitchen', 'bar'], true)) {
            return $query->join($source.'_tickets as ticket', 'ticket.id', '=', 'evidence.'.$source.'_ticket_id')
                ->join($source.'_station_profiles as profile', 'profile.id', '=', 'ticket.'.$source.'_station_profile_id')
                ->join('outlet_preparation_stations as scope', 'scope.id', '=', 'profile.preparation_station_id')
                ->select('evidence.*', 'scope.hotel_id as scope_hotel', 'scope.outlet_id as scope_outlet');
        }

        if ($source === 'service_request') {
            $query->join('customer_service_requests as request', 'request.id', '=', 'evidence.customer_service_request_id')
                ->join('customer_sessions as scope', 'scope.id', '=', 'request.customer_session_id');
        } else {
            $query->join('customer_sessions as scope', 'scope.id', '=', 'evidence.customer_session_id');
        }

        return $query->select('evidence.*', 'scope.hotel_id as scope_hotel', 'scope.outlet_id as scope_outlet');
    }

    public function project(string $source, object $history, MeasurementRecorder $recorder, bool $live = false): void
    {
        $scope = ['hotel_id' => $history->scope_hotel, 'outlet_id' => $history->scope_outlet, 'station_id' => null, 'department_id' => null];
        $emit = fn (Model $subject, string $category, array $metrics, mixed $cancelled = null, ?string $reason = null, array $context = []) => $this->emit(
            $recorder, $source, $history->id, array_replace($scope, $context), $subject, $category, $metrics, $cancelled, $reason, $live,
        );

        if ($source === 'service_request') {
            $request = CustomerServiceRequest::query()->lockForUpdate()->findOrFail($history->customer_service_request_id);
            $assigned = $this->requestAssignments($request, $scope);
            $response = $request->acknowledged_at;
            $completed = $request->completed_at;
            $started = $request->started_at;
            $requested = $request->requested_at;
            $emit($request, $request->request_type, [
                'request_response' => [$requested, $response, $this->responsible($assigned, $response ?? now()), $request->response_due_at, null, true],
                'request_wait' => [$requested, $started, $this->responsible($assigned, $started ?? now())],
                'request_acknowledged_to_start' => [$response, $started, $this->responsible($assigned, $started ?? now())],
                'request_processing' => [$started, $completed, $this->responsible($assigned, $completed ?? now())],
                'request_resolution' => [$requested, $completed, $this->responsible($assigned, $completed ?? now())],
                'request_escalation' => [$requested, $request->escalated_at, null, null, null, true, true],
                'request_assignment_wait' => [$requested, $assigned->first()?->assigned_at],
            ], $request->cancelled_at ?? $request->rejected_at, $request->status);

            return;
        }

        if ($source === 'customer_session') {
            $session = CustomerSession::query()->lockForUpdate()->findOrFail($history->customer_session_id);
            $cancelled = in_array($session->status, ['cancelled', 'expired', 'rejected'], true);
            $firstAssignment = WaiterSessionAssignment::query()->where('outlet_id', $scope['outlet_id'])
                ->where('customer_session_id', $session->id)->min('assigned_at');
            $emit($session, 'session', [
                'session_activation' => [$session->requested_at, $session->started_at],
                'session_duration' => [$session->started_at, $cancelled ? null : $session->closed_at],
                'payment_request_to_session_close' => [$session->payment_requested_at, $cancelled ? null : $session->closed_at],
                'session_assignment_wait' => [$session->requested_at, $firstAssignment],
            ], $cancelled ? $session->closed_at : null, $session->status);

            return;
        }

        if ($source === 'waiter_assignment') {
            $requestAssignment = $history->subject_type === 'request_assignment';
            $model = match ($history->subject_type) {
                'request_assignment' => WaiterRequestAssignment::class,
                'session_assignment' => WaiterSessionAssignment::class,
                default => null,
            };
            if ($model === null) {
                return;
            }

            $assignments = $model::query();
            if (! $requestAssignment) {
                $assignments->where('outlet_id', $scope['outlet_id']);
            }
            $assignment = (clone $assignments)->where('public_id', $history->subject_public_id)
                ->whereHas('customerSession', fn ($query) => $query->where('hotel_id', $scope['hotel_id'])->where('outlet_id', $scope['outlet_id']))
                ->lockForUpdate()->first();
            if ($assignment === null) {
                return;
            }

            $related = $requestAssignment ? 'customer_service_request_id' : 'customer_session_id';
            foreach ($assignments->where($related, $assignment->{$related})
                ->where(fn ($query) => $query->where('id', $assignment->id)->orWhere('ended_at', $assignment->assigned_at))
                ->lazyById(100) as $interval) {
                $profile = $requestAssignment ? $interval->sessionAssignment?->waiter_profile_id : $interval->waiter_profile_id;
                $employee = $profile === null ? null : $this->employee($profile, $scope);
                $emit($interval, 'waiter_coverage', [
                    $requestAssignment ? 'waiter_request_coverage' : 'waiter_session_coverage' => [$interval->assigned_at, $interval->ended_at, $employee, null, null, true],
                ]);
            }

            if ($requestAssignment) {
                $requestHistory = $this->histories('service_request')->where('request.id', $assignment->customer_service_request_id)
                    ->orderByDesc('evidence.id')->first();
                if ($requestHistory !== null) {
                    $this->project('service_request', $requestHistory, $recorder, $live);
                }
            } else {
                $sessionHistory = $this->histories('customer_session')->where('scope.id', $assignment->customer_session_id)
                    ->orderByDesc('evidence.id')->first();
                if ($sessionHistory !== null) {
                    $this->project('customer_session', $sessionHistory, $recorder, $live);
                }
            }

            return;
        }

        $model = $source === 'kitchen' ? KitchenTicket::class : BarTicket::class;
        $ticket = $model::query()->lockForUpdate()->findOrFail($history->{$source.'_ticket_id'});
        $station = $ticket->{$source.'StationProfile'}->preparationStation()->withTrashed()->firstOrFail();
        $context = ['station_id' => $station->id, 'department_id' => $station->department_id];
        $terminal = $ticket->cancelled_at ?? $ticket->rejected_at;
        $preparationRequired = $source !== 'bar' || $ticket->items()
            ->whereColumn('cancelled_quantity', '<', 'quantity')
            ->where(fn ($query) => $query->whereNull('fulfillment_method')->orWhere('fulfillment_method', '!=', 'direct_stock'))
            ->exists();
        $firstReady = null;
        $firstCollection = $ticket->ready_at === null ? null : $ticket->histories()->where('event', 'item_quantity_collected')
            ->whereNotNull('created_at')->where('created_at', '>=', $ticket->ready_at)->min('created_at');
        $itemEvents = [];
        $cancellations = [];
        foreach ($ticket->histories()->whereIn('event', ['item_quantity_ready', 'item_quantity_collected', 'ticket_cancelled'])->lazyById(100) as $evidence) {
            $details = $evidence->details ?? [];
            if ($evidence->event === 'item_quantity_ready' && ($details['fulfillment_method'] ?? null) !== 'direct_stock') {
                $firstReady ??= $evidence->created_at;
            }
            if (isset($details['item_public_id'])) {
                $itemEvents[$details['item_public_id']][$evidence->event] ??= $evidence->created_at;
            }
            foreach ($details['changes'] ?? [] as $change) {
                if (isset($change['item_public_id'])) {
                    $cancellations[$change['item_public_id']] = $evidence->created_at;
                }
            }
        }
        $estimated = $ticket->original_estimated_ready_at ?? $ticket->estimated_ready_at;
        $estimate = $estimated && $ticket->accepted_at
            ? Timing::elapsed(Timing::instant($ticket->accepted_at), Timing::instant($estimated)) : null;
        $preparationMetrics = $preparationRequired || $ticket->preparation_started_at !== null ? [
            'ticket_queue' => [$ticket->accepted_at, $ticket->preparation_started_at, null, null, null, false, false, $ticket->ready_at],
            'ticket_preparation' => [$ticket->preparation_started_at, $ticket->ready_at],
            'ticket_first_ready' => [$ticket->preparation_started_at, $firstReady, null, null, null, false, true],
        ] : [
            'ticket_queue' => [$ticket->accepted_at, $ticket->preparation_started_at, null, null, null, true, false, $ticket->ready_at],
        ];
        $emit($ticket, $source, [
            'ticket_acceptance' => [$ticket->received_at, $ticket->accepted_at],
            ...$preparationMetrics,
            'ticket_readiness' => [$ticket->received_at, $ticket->ready_at],
            'ticket_accepted_to_ready' => [$ticket->accepted_at, $ticket->ready_at, null, null, $estimate],
            'ticket_collection' => [$ticket->ready_at, $ticket->collected_at],
            'ticket_ready_to_first_collection' => [$ticket->ready_at, $firstCollection, null, null, null, false, true],
        ], $terminal, $ticket->status, $context);

        foreach ($ticket->items()->lazyById(100) as $item) {
            $category = $source === 'bar' ? $item->fulfillment_method : 'kitchen';
            $preparation = $category === 'direct_stock' ? [] : ['item_preparation' => [$item->preparation_started_at, $item->ready_at]];
            $itemCancelled = $item->cancelled_quantity >= $item->quantity;
            $milestones = $itemEvents[$item->public_id] ?? [];
            $partialReady = $milestones['item_quantity_ready'] ?? null;
            $partialCollected = $milestones['item_quantity_collected'] ?? null;
            $emit($item, $category ?? $source, [
                ...$preparation,
                'item_readiness' => [$ticket->received_at, $item->ready_at],
                'item_collection' => [$item->ready_at, $item->collected_at],
                'item_first_ready' => [$ticket->received_at, $partialReady, null, null, null, false, true],
                'item_first_collection' => [$partialReady, $partialCollected, null, null, null, false, true],
            ], $itemCancelled ? ($cancellations[$item->public_id] ?? $terminal) : $terminal,
                $itemCancelled ? 'cancelled' : $ticket->status, $context);
        }
    }

    private function emit(MeasurementRecorder $recorder, string $source, int $historyId, array $scope, Model $subject, string $category, array $metrics, mixed $cancelled, ?string $reason, bool $live): void
    {
        foreach ($metrics as $type => $metric) {
            [$start, $end, $employee, $deadline, $estimate, $sourcePolicy, $completionOnly, $localCancellation] = $metric + array_fill(0, 8, null);
            if (($completionOnly && $end === null) || ($start === null && $end === null)) {
                continue;
            }

            $terminal = in_array($reason, ['cancelled', 'rejected', 'expired'], true);
            $recorder->record($scope, $source, $historyId, $subject->public_id, $category, $type,
                Timing::instant($start), Timing::instant($end), Timing::instant($cancelled ?? $localCancellation),
                $terminal ? $reason : ($localCancellation ? 'not_required' : null),
                $employee, Timing::instant($deadline), $estimate, (bool) $sourcePolicy, $live);
        }
    }

    private function requestAssignments(CustomerServiceRequest $request, array $scope): Collection
    {
        return DB::table('waiter_request_assignments as assignment')
            ->join('waiter_session_assignments as session_assignment', 'session_assignment.id', '=', 'assignment.waiter_session_assignment_id')
            ->join('waiter_profiles as profile', 'profile.id', '=', 'session_assignment.waiter_profile_id')
            ->where('assignment.customer_service_request_id', $request->id)
            ->where('assignment.customer_session_id', $request->customer_session_id)
            ->where('session_assignment.outlet_id', $scope['outlet_id'])->where('profile.outlet_id', $scope['outlet_id'])
            ->where('profile.hotel_id', $scope['hotel_id'])
            ->orderBy('assignment.assigned_at')->orderBy('assignment.id')
            ->get(['assignment.assigned_at', 'assignment.ended_at', 'profile.user_id']);
    }

    private function responsible(Collection $assignments, mixed $instant): ?int
    {
        if ($instant === null) {
            return null;
        }

        $time = Timing::instant($instant)->toDateTimeString();

        return $assignments->last(fn (object $row): bool => $row->assigned_at <= $time && ($row->ended_at === null || $row->ended_at >= $time))?->user_id;
    }

    private function employee(int $profile, array $scope): ?int
    {
        return DB::table('waiter_profiles')->where('id', $profile)->where('hotel_id', $scope['hotel_id'])
            ->where('outlet_id', $scope['outlet_id'])->value('user_id');
    }
}
