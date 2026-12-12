<?php

namespace App\Modules\ServiceTime\Controllers;

use App\Modules\ServiceTime\Contracts\ServiceTimeAccess;
use App\Modules\ServiceTime\Policies\MeasurementScope;
use App\Modules\ServiceTime\Requests\MeasurementFilters;
use App\Modules\ServiceTime\Resources\MeasurementResource;
use App\Modules\ServiceTime\Services\MeasurementQuery;
use App\Modules\ServiceTime\Services\MeasurementRecorder;
use App\Modules\ServiceTime\Services\PerformanceReport;
use App\Modules\ServiceTime\Services\Timing;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

final class MeasurementController
{
    public function __construct(
        private MeasurementScope $scope,
        private ServiceTimeAccess $access,
        private MeasurementQuery $filters,
        private MeasurementRecorder $recorder,
        private PerformanceReport $report,
    ) {}

    public function index(MeasurementFilters $request): AnonymousResourceCollection
    {
        $hotel = $request->route('hotel');
        $outlet = $request->route('outlet');
        $view = $request->route('view', 'all');
        $own = in_array($view, ['own', 'own-active', 'own-overdue'], true);
        $station = $request->route('assignedStation');
        $permission = match (true) {
            $station !== null => 'service-time.view-assigned',
            $own => 'service-time.view-own',
            default => 'service-time.view',
        };
        $query = $this->scope->query($request->user(), $hotel, $outlet, $permission);
        if ($own) {
            $this->scope->own($query, $request->user());
        }
        if ($station !== null) {
            $this->scope->assignedStation($query, $request->user(), $station, $outlet);
        }
        $filters = $request->validated();
        if (isset($filters['employee'])) {
            $this->access->hotel($request->user(), $hotel, 'service-time.employee-report');
        }
        if (in_array($view, ['active', 'overdue', 'own-active', 'own-overdue'], true)) {
            $query->where('status', 'running');
        }
        if (in_array($view, ['overdue', 'own-overdue'], true)) {
            $query->where('deadline_at', '<', Timing::instant(now()));
        }
        $bounds = isset($filters['from']) || isset($filters['period']) || isset($filters['operating_date']) || $view === 'all'
            ? $this->filters->bounds($filters, $this->filters->timezone($hotel), $outlet) : null;

        return MeasurementResource::collection($this->filters->withTargetVersion($this->filters->filter($query, $filters, $bounds))
            ->orderByDesc('id')->cursorPaginate($filters['per_page'] ?? 25)->withQueryString());
    }

    public function show(Request $request): MeasurementResource
    {
        $hotel = $request->route('hotel');
        $outlet = $request->route('outlet');
        $row = $this->filters->withTargetVersion($this->lookup($request, $hotel, $outlet, $request->route('measurement'), 'service-time.view'))->first();
        abort_if($row === null, 404);

        return new MeasurementResource($row);
    }

    public function history(Request $request): JsonResponse
    {
        $hotel = $request->route('hotel');
        $outlet = $request->route('outlet');
        $id = $this->lookup($request, $hotel, $outlet, $request->route('measurement'), 'service-time.view')->value('id');
        abort_if($id === null, 404);
        $history = DB::table('service_time_histories')->where('measurement_id', $id)->orderByDesc('id')
            ->cursorPaginate(25)->through(function (object $row): array {
                $details = json_decode($row->details, true, flags: JSON_THROW_ON_ERROR);
                unset($details['employee_id'], $details['source_history_id'], $details['reason'], $details['previous_reason']);

                return ['id' => $row->id, 'event' => $row->event, 'at' => $row->created_at, 'details' => $details];
            });
        $breach = DB::table('service_time_breaches')->where('measurement_id', $id)
            ->first(['occurred_at', 'detected_at', 'resolved_at', 'delay_seconds']);

        return response()->json(['history' => $history, 'breach' => $breach]);
    }

    public function summary(MeasurementFilters $request): JsonResponse
    {
        $hotel = $request->route('hotel');
        $outlet = $request->route('outlet');
        $filters = $request->validated();
        $group = $request->route('dimension', 'summary');
        $query = $this->scope->query($request->user(), $hotel, $outlet, 'service-time.report');
        if ($group === 'employee' || isset($filters['employee'])) {
            $this->access->hotel($request->user(), $hotel, 'service-time.employee-report');
        }
        if ($request->route('report_source') !== null) {
            $filters['source'] = $request->route('report_source');
        }
        $timezone = $this->filters->timezone($hotel);
        $bounds = $this->filters->bounds($filters, $timezone, $outlet);
        $data = $this->report->summarize($this->filters->filter($query, $filters, $bounds), $timezone, $group);
        $table = match ($group) {
            'outlet' => 'outlets',
            'department' => 'departments',
            'station' => 'outlet_preparation_stations',
            default => null,
        };
        if ($table !== null) {
            $publicIds = DB::table($table)->whereIn('id', array_unique(array_column($data, 'dimension')))->pluck('public_id', 'id');
            foreach ($data as &$entry) {
                $entry['dimension'] = $publicIds[$entry['dimension']] ?? null;
            }
        }

        return response()->json([
            'data' => $data, 'dimension' => $group, 'timezone' => $timezone,
            'from' => $bounds[0]->toIso8601String(), 'until' => $bounds[1]->toIso8601String(),
        ]);
    }

    public function annotate(Request $request): MeasurementResource
    {
        $hotel = $request->route('hotel');
        $outlet = $request->route('outlet');
        $invalidate = $request->route('operation') === 'invalidate';
        $query = $this->lookup($request, $hotel, $outlet, $request->route('measurement'), $invalidate ? 'service-time.correct' : 'service-time.classify');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
        $row = DB::transaction(function () use ($request, $query, $reason, $invalidate): object {
            $row = (clone $query)->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_if($row->terminal_reason === 'invalidated', 409, 'Measurement is already invalidated.');
            if (! $invalidate) {
                abort_unless(
                    ($row->delay_seconds ?? 0) > 0 || ($row->status === 'running' && $row->deadline_at && $row->deadline_at < now()->toDateTimeString()),
                    409, 'Only delayed measurements can be classified.',
                );
            }
            $values = $invalidate
                ? ['status' => 'invalid', 'terminal_reason' => 'invalidated', 'data_quality' => 'manual_invalidation']
                : ['delay_reason' => $reason];
            $query->update($values + ['updated_at' => now()]);
            $this->recorder->audit($row->id, $invalidate ? 'invalidated' : 'delay_classified', [
                'reason' => $reason, 'previous_reason' => $row->delay_reason, 'previous_status' => $row->status,
            ], $request->user()->id);
            if ($invalidate) {
                DB::table('service_time_breaches')->where('measurement_id', $row->id)->whereNull('resolved_at')
                    ->update(['resolved_at' => now()]);
            }

            return $this->filters->withTargetVersion($query)->first();
        }, 3);

        return new MeasurementResource($row);
    }

    private function lookup(Request $request, string $hotel, ?string $outlet, ?string $measurement, string $permission): Builder
    {
        abort_if($measurement === null, 404);

        return $this->scope->query($request->user(), $hotel, $outlet, $permission)->where('public_id', $measurement);
    }
}
