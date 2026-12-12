<?php

namespace App\Providers;

use App\Modules\ServiceTime\Contracts\OrderTimingSource;
use App\Modules\ServiceTime\Contracts\ServiceTimeAccess;
use App\Modules\ServiceTime\Policies\TenantServiceTimeAccess;
use App\Modules\ServiceTime\Services\OperationalSources;
use App\Modules\ServiceTime\Services\SourceInbox;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;

final class ServiceTimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ServiceTimeAccess::class, TenantServiceTimeAccess::class);
    }

    public function boot(Dispatcher $events): void
    {
        $this->loadRoutesFrom(base_path('routes/modules/service-time.php'));

        foreach (OperationalSources::HISTORIES as $source => $model) {
            $events->listen('eloquent.created: '.$model, function (Model $history) use ($source): void {
                $this->app->make(SourceInbox::class)->capture($source, $history->id);
            });
        }

        $orderEvent = 'App\\Modules\\Order\\Events\\OrderEvent';
        if (class_exists($orderEvent) && $this->app->bound(OrderTimingSource::class)) {
            $events->listen($orderEvent, function (object $event): void {
                $this->app->make(SourceInbox::class)->capture('order', $event->historyId);
            });
        }

        if (config('service_time.schedule_enabled')) {
            $this->app->booted(fn () => Schedule::command('irp:service-time-monitor')->everyMinute()->withoutOverlapping(5));
        }
    }
}
