<?php

namespace App\Console\Commands;

use App\Modules\Notification\Jobs\ProcessNotification;
use App\Modules\Notification\Services\NotificationSources;
use App\Modules\Notification\Services\NotificationStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ProcessOperationalNotifications extends Command
{
    protected $signature = 'irp:notifications-process {--reconcile : Recover supported history entries from the last 24 hours}';

    protected $description = 'Process notification outbox entries, delivery retries and repeat alerts';

    public function handle(NotificationSources $sources, NotificationStore $store): int
    {
        if ($this->option('reconcile')) {
            foreach ([...array_keys(NotificationSources::HISTORIES), 'order'] as $source) {
                $sources->reconcile($source, 100);
            }
        }

        DB::table('notification_outbox')->whereNull('processed_at')->whereNull('failed_at')
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')->limit(100)
            ->pluck('id')->each(fn ($id) => ProcessNotification::dispatch($id, true));

        $due = DB::table('operational_notifications')->where('check_at', '<=', now())
            ->orderBy('check_at')->orderBy('id')->limit(200)->pluck('id');
        foreach ($due as $id) {
            DB::transaction(function () use ($id, $store): void {
                $notice = DB::table('operational_notifications')->where('check_at', '<=', now())->lockForUpdate()->find($id);
                if ($notice !== null) {
                    $source = DB::table('notification_outbox')->where('id', $notice->outbox_id)->value('source');
                    $store->refreshRecipients($notice, $source);
                }
            }, 3);
        }

        DB::table('notification_recipients')->where(function ($query): void {
            $query->where('due_at', '<=', now())->orWhere(fn ($query) => $query
                ->where('status', 'processing')->where('lease_until', '<=', now()));
        })->orderBy('id')->limit(200)->pluck('id')->each(fn ($id) => ProcessNotification::dispatch($id, false));

        return self::SUCCESS;
    }
}
