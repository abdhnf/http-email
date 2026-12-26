<?php

namespace App\Http\Middleware;

use App\Http\ApiError;
use App\Inbound\SignatureVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyInboundSignature
{
    public function __construct(private readonly SignatureVerifier $signatures) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->signatures->configured()) {
            return ApiError::make(503, 'inbound_disabled', 'Receiving is off: MAILROUTE_INBOUND_SECRET is not set.');
        }

        $valid = $this->signatures->verify(
            $request->method(),
            $request->getPathInfo(),
            (string) $request->header('X-Mailroute-Timestamp'),
            (string) $request->header('X-Mailroute-Envelope'),
            (string) $request->header('X-Mailroute-Signature'),
        );

        return $valid ? $next($request) : ApiError::make(401, 'invalid_signature', 'Invalid or expired signature.');
    }
}
