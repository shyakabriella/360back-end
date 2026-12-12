<?php

namespace App\Modules\ServiceTime\Services;

use App\Modules\ServiceTime\Contracts\OrderTimingSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SourceInbox
{
    public function __construct(private OperationalSources $sources, private MeasurementRecorder $recorder) {}

    public function capture(string $source, int $historyId): void
    {
        if (! Schema::hasTable('service_time_source_events')) {
            return;
        }

        DB::table('service_time_source_events')->upsert([
            'source' => $source, 'history_id' => $historyId, 'available_at' => now(),
        ], ['source', 'history_id'], ['history_id']);
    }

    public function process(int $limit): array
    {
        $processed = 0;
        $failed = 0;
        $events = DB::table('service_time_source_events')->whereNull('processed_at')
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')->limit($limit)->get();
        foreach ($events as $event) {
            try {
                $processed += (int) DB::transaction(function () use ($event): bool {
                    $pending = DB::table('service_time_source_events')->where('id', $event->id)
                        ->whereNull('processed_at')->where('available_at', '<=', now());
                    if ($pending->lockForUpdate()->first() === null) {
                        return false;
                    }

                    $this->project($event->source, $event->history_id, true);
                    $pending->update(['processed_at' => now()]);

                    return true;
                }, 3);
            } catch (Throwable $exception) {
                $failed++;
                DB::table('service_time_source_events')->where('id', $event->id)->whereNull('processed_at')
                    ->increment('attempts', 1, ['available_at' => now()->addMinutes(5)]);
                report($exception);
            }
        }

        return [$processed, $failed];
    }

    public function project(string $source, int $historyId, bool $live = false): void
    {
        if ($source === 'order') {
            app(OrderTimingSource::class)->project($historyId, $this->recorder);

            return;
        }

        $history = $this->sources->histories($source)->where('evidence.id', $historyId)->first();
        if ($history !== null) {
            $this->sources->project($source, $history, $this->recorder, $live);
        }
    }
}
