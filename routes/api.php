<?php

use App\Http\Controllers\Api\BroadcastController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\EmailController;
use App\Http\Controllers\Api\RoutingController;
use App\Http\Controllers\Api\SegmentController;
use App\Http\Controllers\Api\TemplateController;
use App\Http\Controllers\InboundController;
use App\Http\Middleware\VerifyInboundSignature;
use Illuminate\Support\Facades\Route;

// Paths mirror https://api.resend.com so the Resend SDKs work by changing the base URL.
// Everything is also available under /v1. Each endpoint is described in App\Http\ApiReference, which feeds the
// docs page and the OpenAPI file; ApiReferenceTest fails when the two drift apart.
$routes = function () {
    Route::middleware(['api.key', 'throttle:email-api'])->group(function () {
        Route::post('emails', [EmailController::class, 'store']);
        Route::post('emails/batch', [EmailController::class, 'batch']);
    });

    Route::middleware(['api.key:read', 'throttle:email-api'])->group(function () {
        Route::get('emails', [EmailController::class, 'index']);
        Route::get('emails/{id}', [EmailController::class, 'show']);
        Route::patch('emails/{id}', [EmailController::class, 'update']);
        Route::post('emails/{id}/cancel', [EmailController::class, 'cancel']);
        Route::post('emails/{id}/retry', [EmailController::class, 'retry']);
        Route::get('emails/{id}/attempts', [EmailController::class, 'attempts']);
        Route::get('providers', [RoutingController::class, 'providers']);
        Route::get('routes', [RoutingController::class, 'routes']);
    });

    Route::middleware(['api.key:full', 'throttle:email-api'])->group(function () {
        foreach (['templates' => TemplateController::class, 'contacts' => ContactController::class, 'segments' => SegmentController::class, 'broadcasts' => BroadcastController::class] as $resource => $controller) {
            Route::get($resource, [$controller, 'index']);
            Route::post($resource, [$controller, 'store']);
            Route::get("{$resource}/{id}", [$controller, 'show']);
            Route::delete("{$resource}/{id}", [$controller, 'destroy']);
        }

        Route::patch('templates/{id}', [TemplateController::class, 'update']);
        Route::post('templates/{id}/duplicate', [TemplateController::class, 'duplicate']);

        Route::patch('contacts/{id}', [ContactController::class, 'update']);
        Route::get('contacts/{id}/segments', [ContactController::class, 'segments']);
        Route::post('contacts/{id}/segments/{segment}', [ContactController::class, 'addSegment']);
        Route::delete('contacts/{id}/segments/{segment}', [ContactController::class, 'removeSegment']);

        Route::post('broadcasts/{id}/send', [BroadcastController::class, 'send']);
        Route::post('broadcasts/{id}/pause', [BroadcastController::class, 'pause']);
        Route::post('broadcasts/{id}/resume', [BroadcastController::class, 'resume']);
        Route::post('broadcasts/{id}/cancel', [BroadcastController::class, 'cancel']);
    });
};

// Called by the Cloudflare Worker in workers/inbound, signed with a shared secret instead of an API key.
Route::middleware(VerifyInboundSignature::class)->prefix('inbound')->group(function () {
    Route::post('email', [InboundController::class, 'store'])->name('inbound.email');
    Route::get('mailboxes', [InboundController::class, 'mailboxes'])->name('inbound.mailboxes');
});

Route::group([], $routes);
Route::prefix('v1')->group($routes);
