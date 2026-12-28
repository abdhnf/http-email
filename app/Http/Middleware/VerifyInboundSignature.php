<?php

namespace App\Http\Middleware;

use App\Http\ApiError;
use App\Inbound\SignatureVerifier;
use App\Inbound\WorkerStatus;
use App\Models\InboundWorker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Finds out which Worker is calling. The controller gets it as a WorkerStatus in the request attributes. */
class VerifyInboundSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('X-Mailroute-Worker');
        $worker = $id === '' ? null : InboundWorker::findActive($id);

        if ($id === '') {
            // From before Workers had an ID, or set up without one.
            $secrets = SignatureVerifier::builtInSecrets();
            if ($secrets === []) {
                return ApiError::make(503, 'inbound_disabled', 'Receiving is off: MAILROUTE_INBOUND_SECRET is not set.');
            }
        } else {
            // An unknown or disabled Worker goes through the same steps, so the answer does not tell them apart.
            $secrets = $worker?->secrets() ?: ['current' => bin2hex(random_bytes(32))];
        }

        $match = SignatureVerifier::match(
            $secrets,
            $request->method(),
            $request->getPathInfo(),
            (string) $request->header('X-Mailroute-Timestamp'),
            (string) $request->header('X-Mailroute-Envelope'),
            (string) $request->header('X-Mailroute-Signature'),
        );
        if ($match === null) {
            return ApiError::make(401, 'invalid_signature', 'Invalid or expired signature.');
        }

        $request->attributes->set(WorkerStatus::class, new WorkerStatus($worker, usedCurrentSecret: $match === 'current'));

        return $next($request);
    }
}
