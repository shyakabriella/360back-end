<?php

namespace App\Providers;

use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Services\BarEmployeeEligibility;
use App\Modules\CustomerSession\Events\CustomerSessionClosed;
use App\Modules\ServiceRequest\Services\ServiceRequestSessionSynchronizationService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BarStaffEligibilityVerifier::class, BarEmployeeEligibility::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('auth-login', function (Request $request) {
            $email = $request->input('email');

            $email = is_string($email)
                ? strtolower(trim($email))
                : 'invalid';

            return [
                Limit::perMinute(30)
                    ->by('ip:'.$request->ip()),

                Limit::perMinute(5)
                    ->by('login:'.hash('sha256', $email.'|'.$request->ip())),
            ];
        });

        RateLimiter::for('service-request-customer-write', function (Request $request) {
            $participant = $request->attributes->get('customer_participant');

            return Limit::perMinute(config('service_requests.customer_rate_limit_per_minute', 10))
                ->by($participant ? 'participant:'.$participant->id : 'ip:'.$request->ip());
        });

        Event::listen(CustomerSessionClosed::class, function (CustomerSessionClosed $event): void {
            if (! config('service_requests.schedule_enabled')) {
                return;
            }

            try {
                app(ServiceRequestSessionSynchronizationService::class)->synchronize($event->sessionId);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });
    }
}
