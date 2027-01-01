<?php

namespace App\Http\Middleware;

use App\MiniApp\MiniApp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For the pages of the Mini App. Its entrance explains what is missing. Also runs for Livewire actions. */
class EnsureMiniAppSession
{
    public function __construct(private readonly MiniApp $miniApp) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->miniApp->admits($request->user()) ? $next($request) : redirect()->route('mini');
    }
}
