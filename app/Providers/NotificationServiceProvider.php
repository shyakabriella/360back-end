<?php

namespace App\Providers;

use App\Domain\HotelManagement\TenantAccess;
use App\Models\BarTicketHistory;
use App\Models\CustomerServiceRequestHistory;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\Bar\Events\BarTicketChanged;
use App\Modules\CustomerSession\Events\CustomerSessionClosed;
use App\Modules\Notification\Contracts\NotificationTransport;
use App\Modules\Notification\Services\LaravelNotificationTransport;
use App\Modules\Notification\Services\NotificationSources;
use App\Modules\ServiceRequest\Events\ServiceRequestEvent;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

final class NotificationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(NotificationTransport::class, LaravelNotificationTransport::class);
    }

    public function boot(Dispatcher $events, NotificationSources $sources): void
    {
        if (class_exists(TenantAccess::class)) {
            foreach (array_keys(config('notification_permissions')) as $permission) {
                Gate::define($permission, fn (User $user, Hotel $hotel): bool => $this->app->make(TenantAccess::class)
                    ->hotel($user, $hotel, $permission)->allowed());
            }
        }

        foreach (NotificationSources::HISTORIES as $source => $model) {
            $events->listen('eloquent.created: '.$model, function (Model $history) use ($source, $sources): void {
                $sources->append($source, $history->id, $history->event);
            });
        }

        $events->listen('App\\Modules\\ServiceRequest\\Events\\ServiceRequest*', function (string $name, array $payload) use ($sources): void {
            $event = $payload[0] ?? null;
            if ($event instanceof ServiceRequestEvent && Schema::hasTable('notification_outbox')) {
                $history = CustomerServiceRequestHistory::query()->find($event->historyId);
                if ($history) {
                    $sources->append('service_request', $history->id, $history->event);
                }
            }
        });

        $events->listen(BarTicketChanged::class, function (BarTicketChanged $event) use ($sources): void {
            if (! Schema::hasTable('notification_outbox')) {
                return;
            }

            $history = BarTicketHistory::query()->where('operation_id', $event->operationId)
                ->where('event', $event->type)
                ->whereHas('barTicket', fn ($query) => $query->where('public_id', $event->ticketPublicId))
                ->first();

            if ($history) {
                $sources->append('bar', $history->id, $history->event);
            }
        });

        $events->listen(CustomerSessionClosed::class, function (CustomerSessionClosed $event): void {
            if (Schema::hasTable('operational_notifications')) {
                DB::table('operational_notifications')->where('customer_session_id', $event->sessionId)
                    ->where('actionable', true)->whereNotNull('check_at')->update(['check_at' => now()]);
            }
        });

        $orderEvent = 'App\\Modules\\Order\\Events\\OrderEvent';
        if (class_exists($orderEvent)) {
            $events->listen($orderEvent, function (object $event) use ($sources): void {
                $sources->append('order', $event->historyId, $event->type);
            });
        }

        if (config('operational_notifications.schedule_enabled')) {
            $this->app->booted(fn () => Schedule::command('irp:notifications-process --reconcile')
                ->everyThirtySeconds()->withoutOverlapping(5));
        }
    }
}
