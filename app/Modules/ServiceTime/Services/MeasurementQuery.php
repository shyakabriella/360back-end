<?php

namespace App\Modules\ServiceTime\Services;

use App\Models\Hotel;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\Settings\Services\HotelSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MeasurementQuery
{
    public function timezone(string $hotel): string
    {
        if (class_exists(Hotel::class) && app()->bound(HotelSettingsRepository::class)) {
            $model = Hotel::query()->where('public_id', $hotel)->firstOrFail();

            return app(HotelSettingsService::class)->get($model, 'general.timezone');
        }

        return config('hotel_defaults.general.timezone', 'UTC');
    }

    public function bounds(array $filters, string $timezone, ?string $outlet = null): array
    {
        if (isset($filters['operating_date'])) {
            return $this->operatingBounds($filters['operating_date'], $timezone, $outlet);
        }

        $today = CarbonImmutable::today($timezone);
        $period = $filters['period'] ?? (isset($filters['from']) ? 'custom' : 'today');
        [$from, $until] = match ($period) {
            'yesterday' => [$today->subDay(), $today],
            'this_week' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today->addDay()],
            'this_month' => [$today->startOfMonth(), $today->addDay()],
            'custom' => [CarbonImmutable::parse($filters['from'], $timezone), CarbonImmutable::parse($filters['to'], $timezone)->addDay()],
            default => [$today, $today->addDay()],
        };
        if ($until > $from->addDays(31)) {
            throw ValidationException::withMessages(['to' => 'Choose at most 31 calendar days.']);
        }

        return [$from->utc(), $until->utc()];
    }

    public function withTargetVersion(Builder $query): Builder
    {
        return $query->select('service_time_measurements.*')->addSelect([
            'target_version' => DB::table('service_time_targets')->select('public_id')
                ->whereColumn('id', 'service_time_measurements.target_id'),
        ]);
    }

    public function filter(Builder $query, array $filters, ?array $bounds): Builder
    {
        foreach (['category', 'measurement_type', 'status', 'source', 'employee'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key === 'employee' ? 'employee_id' : $key, $filters[$key]);
            }
        }

        foreach ([
            'department' => ['departments', 'department_id'],
            'station' => ['outlet_preparation_stations', 'station_id'],
            'target_version' => ['service_time_targets', 'target_id'],
        ] as $filter => [$table, $column]) {
            if (isset($filters[$filter])) {
                $query->whereIn($column, DB::table($table)->where('public_id', $filters[$filter])->select('id'));
            }
        }

        if (array_key_exists('breached', $filters)) {
            $query->whereExists(fn ($breaches) => $breaches->selectRaw('1')->from('service_time_breaches')
                ->whereColumn('measurement_id', 'service_time_measurements.id'), 'and', ! (bool) $filters['breached']);
        }

        if (isset($filters['due_within_seconds'])) {
            $now = Timing::instant(now());
            $query->where('status', 'running')->whereBetween('deadline_at', [$now, $now->addSeconds((int) $filters['due_within_seconds'])]);
        }

        if ($bounds !== null) {
            $query->where(function (Builder $range) use ($bounds): void {
                $range->where('started_at', '>=', $bounds[0])->where('started_at', '<', $bounds[1])
                    ->orWhere(function (Builder $missing) use ($bounds): void {
                        $missing->whereNull('started_at')->where('ended_at', '>=', $bounds[0])->where('ended_at', '<', $bounds[1]);
                    });
            });
        }

        return $query;
    }

    private function operatingBounds(string $date, string $timezone, ?string $outlet): array
    {
        $day = CarbonImmutable::parse($date, $timezone)->startOfDay();
        $hours = $outlet === null ? null : DB::table('outlet_operating_hours as hours')
            ->join('outlets', 'outlets.id', '=', 'hours.outlet_id')->where('outlets.public_id', $outlet)
            ->where('hours.day_of_week', $day->dayOfWeekIso)->first();

        if ($hours === null || $hours->is_closed) {
            throw ValidationException::withMessages(['operating_date' => 'No open operating period for this outlet and date.']);
        }

        if ($hours->is_open_24_hours) {
            return [$day->utc(), $day->addDay()->utc()];
        }

        if ($hours->opens_at === null || $hours->closes_at === null) {
            throw ValidationException::withMessages(['operating_date' => 'The operating period has incomplete opening hours.']);
        }

        $opening = $day->setTimeFromTimeString($hours->opens_at);
        $closingDay = $hours->closes_at <= $hours->opens_at ? $day->addDay() : $day;
        $closing = $closingDay->setTimeFromTimeString($hours->closes_at);

        return [$opening->utc(), $closing->utc()];
    }
}
