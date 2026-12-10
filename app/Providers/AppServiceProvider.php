<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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

        //
    }
}
