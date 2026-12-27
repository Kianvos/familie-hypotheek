<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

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
        RateLimiter::for('two-factor', function (Request $request): array {
            $account = $request->session()->get('two_factor.login.id') ?? $request->user()?->id;

            return [
                Limit::perMinute(15)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.($account ?? $request->ip()))
                    ->after(fn (Response $response): bool => $response->getStatusCode() === 422),
            ];
        });
    }
}
