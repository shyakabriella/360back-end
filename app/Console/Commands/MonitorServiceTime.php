<?php

namespace App\Console\Commands;

use App\Modules\ServiceTime\Services\MeasurementRecorder;
use App\Modules\ServiceTime\Services\SourceInbox;
use App\Modules\ServiceTime\Services\Timing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MonitorServiceTime extends Command
{
    protected $signature = 'irp:service-time-monitor {--limit=250 : Maximum rows per phase}';

    protected $description = 'Project operational timing events and record newly overdue service targets';

    public function handle(SourceInbox $inbox, MeasurementRecorder $recorder): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Limit must be between 1 and 1000.');

            return self::INVALID;
        }

        [$processed, $failed] = $inbox->process($limit);
        $now = Timing::instant(now());
        $eligible = DB::table('service_time_measurements as measurement')
            ->where('measurement.status', 'running')->where('measurement.deadline_at', '<', $now)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('service_time_breaches as breach')
                ->whereColumn('breach.measurement_id', 'measurement.id'));
        $ids = (clone $eligible)->orderBy('measurement.deadline_at')->orderBy('measurement.id')->limit($limit)->pluck('measurement.id');
        $breached = 0;
        foreach ($ids as $id) {
            try {
                $breached += (int) DB::transaction(function () use ($eligible, $id, $now, $recorder): bool {
                    $measurement = (clone $eligible)->where('measurement.id', $id)->lockForUpdate()->first();
                    if ($measurement === null) {
                        return false;
                    }

                    $recorder->observeBreach($measurement, $now, (bool) $measurement->live_capture);

                    return true;
                }, 3);
            } catch (Throwable $exception) {
                $failed++;
                report($exception);
            }
        }

        $this->info("Projected {$processed}; recorded {$breached} breaches; failed {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
