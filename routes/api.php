<?php

use App\Http\Controllers\Api\EmailController;
use App\Http\Controllers\InboundController;
use App\Http\Middleware\VerifyInboundSignature;
use Illuminate\Support\Facades\Route;

// Paths mirror https://api.resend.com so the Resend SDKs work by changing the base URL.
// Everything is also available under /v1.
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
    });
};

// Called by the Cloudflare Worker in workers/inbound, signed with a shared secret instead of an API key.
Route::middleware(VerifyInboundSignature::class)->prefix('inbound')->group(function () {
    Route::post('email', [InboundController::class, 'store'])->name('inbound.email');
    Route::get('mailboxes', [InboundController::class, 'mailboxes'])->name('inbound.mailboxes');
});

Route::group([], $routes);
Route::prefix('v1')->group($routes);
