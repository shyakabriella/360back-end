<?php

namespace App\Providers;

use App\Domain\HotelManagement\ActiveHotelMembership;
use App\Domain\HotelManagement\TenantAccess;
use App\Models\Hotel;
use App\Models\User;
use App\Modules\Bar\Contracts\BarStaffEligibilityVerifier;
use App\Modules\Bar\Services\BarEmployeeEligibility;
use App\Modules\CustomerSession\Events\CustomerSessionClosed;
use App\Modules\Department\Contracts\HotelMembershipVerifier;
use App\Modules\ServiceRequest\Services\ServiceRequestSessionSynchronizationService;
use App\Modules\Settings\Contracts\HotelSettingsRepository;
use App\Modules\Settings\Services\DatabaseHotelSettingsRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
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
        $this->app->bind(HotelMembershipVerifier::class, ActiveHotelMembership::class);
        $this->app->bind(HotelSettingsRepository::class, DatabaseHotelSettingsRepository::class);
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

        foreach (['department_permissions', 'settings_permissions', 'outlet_permissions', 'table_permissions', 'qr_code_permissions', 'customer_session_permissions', 'menu_permissions', 'service_request_permissions'] as $registry) {
            foreach (array_keys(config($registry, [])) as $permission) {
                Gate::define($permission, function (User $user, ?Hotel $hotel = null) use ($permission) {
                    $access = app(TenantAccess::class);

                    return $hotel === null
                        ? in_array($permission, ['department-templates.view', 'settings.defaults.view'], true)
                            && $access->anyActiveHotel($user, $permission)
                        : $access->hotel($user, $hotel, $permission);
                });
            }
        }

        $this->loadRoutesFrom(base_path('routes/module-01.php'));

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
