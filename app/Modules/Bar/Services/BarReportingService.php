<?php

namespace App\Modules\Bar\Services;

use App\Models\BarStationProfile;
use App\Models\BarTicketHistory;
use App\Models\BarTicketItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class BarReportingService
{
    public function workload(BarStationProfile $profile): array
    {
        $active = $profile->tickets()->activePreparation()->count();
        $employee = $profile->tickets()->unresolved()->select('assigned_to')->selectRaw('COUNT(*) AS tickets')->groupBy('assigned_to');
        $assignments = $profile->staffAssignments()->active()->with('user')->get()->keyBy('user_id');

        return [
            'pending' => $profile->tickets()->where('status', 'pending')->count(),
            'active_preparation' => $active,
            'ready_awaiting_collection' => $profile->tickets()->whereHas('items', fn ($query) => $query->whereRaw('ready_quantity > disposed_quantity + collected_quantity'))->count(),
            'local_unresolved' => $profile->tickets()->unresolved()->count(),
            'capacity' => $profile->maximum_concurrent_tickets,
            'capacity_utilization_percent' => round(100 * $active / $profile->maximum_concurrent_tickets, 2),
            'employees' => $employee->get()->map(fn ($row) => [
                'assignment_public_id' => $assignments->get($row->assigned_to)?->public_id,
                'employee' => $assignments->get($row->assigned_to)?->user?->name,
                'tickets' => (int) $row->tickets,
            ])->values(),
        ];
    }

    public function performance(BarStationProfile $profile, CarbonInterface $from, CarbonInterface $to): array
    {
        $tickets = $profile->tickets()->whereBetween('received_at', [$from, $to]);
        $items = BarTicketItem::query()->whereIn('bar_ticket_id', (clone $tickets)->select('id'));
        $quantities = (clone $items)->select('fulfillment_method')->selectRaw('SUM(ready_quantity) AS prepared, SUM(disposed_quantity) AS disposed')
            ->groupBy('fulfillment_method')->get()->mapWithKeys(fn ($row) => [
                $row->fulfillment_method ?? 'unclassified' => ['prepared' => (int) $row->prepared, 'disposed' => (int) $row->disposed],
            ]);

        $difference = DB::getDriverName() === 'sqlite'
            ? fn ($start, $end) => "unixepoch({$end}) - unixepoch({$start})"
            : fn ($start, $end) => "TIMESTAMPDIFF(SECOND, {$start}, {$end})";

        $timing = (clone $tickets)->selectRaw(
            'AVG('.$difference('received_at', 'accepted_at').') AS average_acceptance_seconds, '.
            'AVG('.$difference('accepted_at', 'ready_at').') AS average_preparation_seconds, '.
            'AVG('.$difference('ready_at', 'collected_at').') AS average_collection_seconds, '.
            'SUM(CASE WHEN ready_at <= original_estimated_ready_at THEN 1 ELSE 0 END) AS on_time, '.
            'SUM(CASE WHEN ready_at > original_estimated_ready_at THEN 1 ELSE 0 END) AS late'
        )->toBase()->first();

        $measured = $timing->on_time + $timing->late;
        $waste = $cancelledPrepared = 0;
        $preparedBy = [];
        $replacementQuantity = (int) (clone $items)->toBase()->selectRaw(
            'COALESCE(SUM(CASE WHEN ready_quantity > quantity THEN ready_quantity - quantity ELSE 0 END), 0) AS total'
        )->value('total');
        foreach (BarTicketHistory::query()->whereIn('bar_ticket_id', (clone $tickets)->select('id'))
            ->whereIn('event', ['waste_recorded', 'ticket_cancelled', 'item_quantity_ready'])->lazyById(250) as $history) {
            if ($history->event === 'waste_recorded') {
                $waste += $history->details['quantity'];
            } elseif ($history->event === 'ticket_cancelled') {
                $cancelledPrepared += collect($history->details['changes'])->sum('prepared_disposed_quantity');
            } else {
                $actor = $history->performed_by ?? 0;
                $preparedBy[$actor] = ($preparedBy[$actor] ?? 0) + $history->details['additional_ready_quantity'];
            }
        }

        $actors = User::query()->whereKey(array_keys($preparedBy))->pluck('name', 'id');
        $employeePerformance = collect($preparedBy)->map(fn (int $quantity, int $actor): array => [
            'employee' => $actors->get($actor),
            'prepared_quantity' => $quantity,
        ])->values();

        return [
            'received' => (clone $tickets)->count(),
            'statuses' => (clone $tickets)->select('status')->selectRaw('COUNT(*) AS total')->groupBy('status')->pluck('total', 'status'),
            'fulfillment' => $quantities,
            'prepared_quantity' => $quantities->sum('prepared'),
            'waste_quantity' => $waste,
            'cancelled_prepared_quantity' => $cancelledPrepared,
            'prepared_above_original_ordered_quantity' => $replacementQuantity,
            'employee_preparation' => $employeePerformance,
            'average_acceptance_seconds' => $timing->average_acceptance_seconds,
            'average_preparation_seconds' => $timing->average_preparation_seconds,
            'average_collection_seconds' => $timing->average_collection_seconds,
            'on_time_percent' => $measured > 0 ? round(100 * $timing->on_time / $measured, 2) : null,
            'late_percent' => $measured > 0 ? round(100 * $timing->late / $measured, 2) : null,
        ];
    }
}
