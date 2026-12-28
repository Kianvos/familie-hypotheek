<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ConfigurePwaSession
{
    public function __construct(private SessionManager $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/pwa/*')) {
            return $next($request);
        }

        $browserSession = config('session');
        config(['session' => [
            ...$browserSession,
            'driver' => 'database',
            'table' => 'pwa_sessions',
            'cookie' => $browserSession['cookie'].'_pwa',
            'path' => '/api/pwa',
            'lifetime' => 7 * 24 * 60,
            'expire_on_close' => false,
        ]]);
        $this->forgetResolvedSession();

        try {
            return $next($request);
        } finally {
            config(['session' => $browserSession]);
            $this->forgetResolvedSession();
        }
    }

    private function forgetResolvedSession(): void
    {
        Auth::forgetGuards();
        app()->forgetInstance('session.store');
        $this->sessions->forgetDrivers();
    }
}
