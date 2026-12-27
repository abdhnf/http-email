<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While two-step verification is required, an owner without it only reaches the account page to set it up. */
class EnsureTwoFactorIsSetUp
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->user()?->mustSetUpTwoFactor() ? redirect()->route('account') : $next($request);
    }
}
