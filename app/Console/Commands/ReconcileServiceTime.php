<?php

namespace App\Console\Commands;

use App\Modules\ServiceTime\Services\OperationalSources;
use App\Modules\ServiceTime\Services\SourceInbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

final class ReconcileServiceTime extends Command
{
    protected $signature = 'irp:service-time-reconcile
        {source : A supported source with durable histories}
        {--hotel= : Internal hotel ID}
        {--outlet= : Internal outlet ID within the hotel}
        {--from= : Inclusive UTC date, YYYY-MM-DD}
        {--to= : Exclusive UTC date, YYYY-MM-DD}
        {--after=0 : Continue after this source history ID}
        {--limit=250 : Maximum history records}
        {--dry-run : Read and count without projecting}';

    protected $description = 'Replay a bounded page of authoritative source histories without historical alerts';

    public function handle(OperationalSources $sources, SourceInbox $inbox): int
    {
        $input = Validator::make(['source' => $this->argument('source')] + $this->options(), [
            'source' => ['required', Rule::in(array_keys(OperationalSources::HISTORIES))],
            'hotel' => ['nullable', 'integer', 'min:1', 'required_with:outlet'],
            'outlet' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after:from'],
            'after' => ['required', 'integer', 'min:0'],
            'limit' => ['required', 'integer', 'between:1,1000'],
        ]);
        if ($input->fails()) {
            $this->error($input->errors()->first());

            return self::INVALID;
        }

        $source = $this->argument('source');
        $base = $sources->histories($source);
        $query = DB::query()->fromSub($base, 'history')->where('id', '>', $this->option('after'));
        foreach (['hotel' => 'scope_hotel', 'outlet' => 'scope_outlet', 'from' => 'created_at', 'to' => 'created_at'] as $option => $column) {
            if ($this->option($option) !== null) {
                $operator = match ($option) {
                    'from' => '>=',
                    'to' => '<',
                    default => '=',
                };
                $value = $this->option($option);
                $query->where($column, $operator, $column === 'created_at' ? $value.' 00:00:00' : $value);
            }
        }

        $ids = $query->orderBy('id')->limit((int) $this->option('limit'))->pluck('id');
        $cursor = $this->option('after');
        $failed = 0;
        foreach ($ids as $id) {
            if (! $this->option('dry-run')) {
                try {
                    DB::transaction(fn () => $inbox->project($source, $id), 3);
                } catch (Throwable $exception) {
                    report($exception);
                    $failed++;
                    $this->error("Projection failed for history {$id}. Resume after {$cursor}.");

                    break;
                }
            }
            $cursor = $id;
        }

        $this->info("Matched {$ids->count()} source histories; next --after={$cursor}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
