<?php

namespace App\Providers;

use DateInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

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
        RateLimiter::for('auth.login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(
                $request->ip().'|'.strtolower((string) $request->input('email', '')),
            );
        });

        // Personal access tokens must be renewed by signing in again after eight hours.
        Passport::personalAccessTokensExpireIn(new DateInterval('PT8H'));
    }
}
