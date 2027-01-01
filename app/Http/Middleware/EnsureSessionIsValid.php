<?php

namespace App\Http\Middleware;

use App\Auth\DashboardGuard;
use App\MiniApp\MiniApp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out users who were deactivated with a session open, and sessions that reached their end. */
class EnsureSessionIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        /** @var DashboardGuard $guard */
        $guard = Auth::guard();

        if (! $user || ($user->is_active && ! $guard->sessionHasEnded())) {
            return $next($request);
        }

        $user->is_active ? $guard->logoutCurrentDevice() : $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Telegram can sign in again by itself.
        if (MiniApp::isRequest($request)) {
            return redirect()->route('mini');
        }

        return redirect()->guest('/login')
            ->with('status', $user->is_active ? 'Your session has ended. Please sign in again.' : 'Your account has been deactivated.');
    }
}
