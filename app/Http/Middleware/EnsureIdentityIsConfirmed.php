<?php

namespace App\Http\Middleware;

use App\Auth\ConfirmedIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Somebody at an unlocked screen must not reach the account page. Also runs for its Livewire actions. */
class EnsureIdentityIsConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        return ConfirmedIdentity::holds($request->user()) ? $next($request) : redirect()->route('account.confirm');
    }
}
