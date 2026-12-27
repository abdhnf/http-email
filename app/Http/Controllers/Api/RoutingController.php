<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Provider;
use App\Models\RoutingRule;
use Illuminate\Http\JsonResponse;

/** Read-only: what can be passed as `provider` and `route` when sending. Never includes credentials. */
class RoutingController extends Controller
{
    public function providers(): JsonResponse
    {
        $providers = Provider::orderBy('priority')->orderBy('id')->get();

        return response()->json(['object' => 'list', 'data' => $providers->map(fn (Provider $p) => [
            'object' => 'provider',
            'id' => (string) $p->id,
            'name' => $p->name,
            'type' => $p->type,
            'from' => $p->from_address ?: null,
            'active' => $p->is_active,
            'available' => $p->isAvailable(),
        ])]);
    }

    public function routes(): JsonResponse
    {
        $rules = RoutingRule::with('providers')->orderBy('priority')->orderBy('id')->get();

        return response()->json(['object' => 'list', 'data' => $rules->map(fn (RoutingRule $r) => [
            'object' => 'route',
            'id' => (string) $r->id,
            'name' => $r->name,
            'strategy' => $r->strategy,
            'default' => $r->is_default,
            'active' => $r->is_active,
            'providers' => $r->providers->pluck('name')->all(),
        ])]);
    }
}
