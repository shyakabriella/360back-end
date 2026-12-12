<?php

namespace App\Modules\Notification\Jobs;

use App\Modules\Notification\Services\NotificationDelivery;
use App\Modules\Notification\Services\NotificationStore;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessNotification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    public int $tries = 3;

    public int $uniqueFor = 90;

    public array $backoff = [15, 60];

    public function __construct(public readonly int $recordId, public readonly bool $outbox)
    {
        $this->onConnection(config('operational_notifications.queue_connection'));
        $this->onQueue(config('operational_notifications.queue'));
    }

    public function uniqueId(): string
    {
        return ($this->outbox ? 'outbox:' : 'delivery:').$this->recordId;
    }

    public function handle(NotificationStore $store, NotificationDelivery $delivery): void
    {
        if ($this->outbox) {
            $notification = $store->materialize($this->recordId);
            $connection = config('operational_notifications.queue_connection') ?: config('queue.default');
            if ($notification !== null && config('queue.connections.'.$connection.'.driver') !== 'sync') {
                try {
                    DB::table('notification_recipients')->where('notification_id', $notification)->where('status', 'pending')
                        ->pluck('id')->each(fn ($id) => self::dispatch($id, false));
                } catch (Throwable) {
                    Log::warning('Notification delivery deferred to scheduled recovery.');
                }
            }

            return;
        }

        $delivery->deliver($this->recordId);
    }

    public function failed(?Throwable $exception): void
    {
        if (! $this->outbox) {
            return;
        }

        DB::transaction(function (): void {
            $entry = DB::table('notification_outbox')->whereNull('processed_at')->lockForUpdate()->find($this->recordId);
            if ($entry === null) {
                return;
            }

            DB::table('notification_outbox')->where('id', $entry->id)->update([
                'failures' => $entry->failures + 1,
                'available_at' => now()->addMinutes(5),
                'failed_at' => $entry->failures >= 2 ? now() : null,
            ]);
        }, 3);
    }
}
