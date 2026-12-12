<?php

namespace App\Modules\ServiceTime\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

final class PerformanceReport
{
    public function summarize(Builder $query, string $timezone, string $group): array
    {
        $rows = (clone $query)->orderBy('id')->limit(20001)->get([
            'source', 'measurement_type', 'category', 'status', 'data_quality', 'started_at', 'deadline_at', 'net_seconds',
            'delay_seconds', 'target_seconds', 'outlet_id', 'department_id', 'station_id', 'employee_id', 'delay_reason',
        ]);
        if ($rows->count() > 20000) {
            throw ValidationException::withMessages(['period' => 'Narrow the report to 20,000 measurements or fewer.']);
        }

        $now = Timing::instant(now())->toDateTimeString();
        $results = [];
        foreach ($rows->groupBy(fn (object $row): string => json_encode([
            $row->source, $row->measurement_type, $row->category, match ($group) {
                'day' => Timing::instant($row->started_at)?->setTimezone($timezone)->toDateString(),
                'outlet' => $row->outlet_id,
                'department' => $row->department_id,
                'station' => $row->station_id,
                'employee' => $row->employee_id,
                'delay' => $row->delay_reason,
                default => null,
            },
        ], JSON_THROW_ON_ERROR)) as $key => $sample) {
            [$source, $type, $category, $dimension] = json_decode($key, true, flags: JSON_THROW_ON_ERROR);
            $completed = $sample->where('status', 'completed')->whereNotNull('net_seconds');
            $durations = $completed->pluck('net_seconds')->sort(SORT_NUMERIC)->values();
            $count = $durations->count();
            $onTime = $completed->filter(fn (object $row): bool => $row->target_seconds !== null && $row->net_seconds <= $row->target_seconds)->count();
            $eligible = $completed->whereNotNull('target_seconds')->count();
            $active = $sample->where('status', 'running');
            $overdue = $active->whereNotNull('deadline_at')->where('deadline_at', '<', $now);
            $results[] = [
                'source' => $source, 'measurement_type' => $type, 'category' => $category, 'dimension' => $dimension,
                'total' => $sample->count(), 'completed' => $completed->count(), 'active' => $active->count(),
                'overdue' => $overdue->count(), 'on_time' => $onTime, 'late' => $eligible - $onTime,
                'cancelled' => $sample->where('status', 'cancelled')->count(), 'rejected' => $sample->where('status', 'rejected')->count(),
                'unconfigured' => $sample->whereNull('target_seconds')->count(),
                'incomplete' => $sample->where('data_quality', '!=', 'verified')->count(),
                'sample_size' => $count, 'target_sample_size' => $eligible,
                'average_seconds' => $count ? round($durations->avg(), 2) : null,
                'median_seconds' => $count ? ($durations[intdiv($count - 1, 2)] + $durations[intdiv($count, 2)]) / 2 : null,
                'p90_seconds' => $count ? $durations[intdiv(9 * $count + 9, 10) - 1] : null,
                'max_delay_seconds' => $this->maximumDelay($sample->max('delay_seconds'), $overdue->min('deadline_at'), $now),
                'compliance_percent' => $eligible ? round(100 * $onTime / $eligible, 2) : null,
            ];
        }

        return $results;
    }

    private function maximumDelay(?int $recorded, ?string $earliestDeadline, string $now): ?int
    {
        if ($earliestDeadline === null) {
            return $recorded;
        }

        return max($recorded ?? 0, Timing::elapsed(Timing::instant($earliestDeadline), Timing::instant($now)));
    }
}
