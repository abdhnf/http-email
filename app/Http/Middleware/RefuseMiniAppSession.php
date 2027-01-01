<?php

namespace App\Http\Middleware;

use App\MiniApp\MiniApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A sign-in from Telegram took no password, so it does not open the dashboard. Also runs for Livewire actions. */
class RefuseMiniAppSession
{
    public function handle(Request $request, Closure $next): Response
    {
        return MiniApp::sessionIsOurs() ? redirect()->route('mini') : $next($request);
    }
}
