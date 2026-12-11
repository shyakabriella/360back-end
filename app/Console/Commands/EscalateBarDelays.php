<?php

namespace App\Console\Commands;

use App\Models\BarTicket;
use App\Models\Hotel;
use App\Modules\Bar\Services\BarDelayEscalationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class EscalateBarDelays extends Command
{
    protected $signature = 'irp:bar-escalate-delays {--batch=100} {--after=0} {--scheduled} {--dry-run}';

    protected $description = 'Find and record overdue beverage preparation obligations';

    public function handle(BarDelayEscalationService $escalation): int
    {
        if (! class_exists(Hotel::class)) {
            $this->error('Bar escalation requires the Hotel module.');

            return self::FAILURE;
        }

        $size = filter_var($this->option('batch'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $after = filter_var($this->option('after'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($size === false || $after === false || ($this->option('scheduled') && $this->option('dry-run'))) {
            $this->error('Use a batch size of 1–500 and a nonnegative cursor. Use dry runs interactively.');

            return self::INVALID;
        }

        $scheduled = $this->option('scheduled');
        $cursorKey = 'irp.bar.delay_scan_cursor';
        $after = $scheduled ? (int) Cache::get($cursorKey, 0) : $after;
        $tickets = BarTicket::query()->unresolved()->where('id', '>', $after)->orderBy('id')->limit($size)
            ->with('barStationProfile.preparationStation.hotel', 'barStationProfile.preparationStation.outlet')->get();

        $processed = $failed = 0;
        foreach ($tickets as $ticket) {
            try {
                $processed += (int) $escalation->escalate($ticket, $this->option('dry-run'));
            } catch (Throwable $exception) {
                $failed++;
                $this->error("Ticket {$ticket->public_id} failed (".class_basename($exception).').');
            }
        }

        $next = $tickets->last()?->id ?? $after;
        if ($scheduled) {
            Cache::put($cursorKey, $tickets->count() < $size ? 0 : $next);
        }

        $this->info("Examined {$tickets->count()}. Processed {$processed}. Failed {$failed}. Next cursor {$next}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
