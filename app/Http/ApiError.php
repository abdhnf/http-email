<?php

namespace App\Http;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** Resend-style error body: {"statusCode": 422, "name": "validation_error", "message": "..."} */
final class ApiError
{
    /** First path segment of every public endpoint, see routes/api.php. */
    private const RESOURCES = ['emails', 'templates', 'contacts', 'segments', 'broadcasts', 'providers', 'routes'];

    private const LABELS = ['ContactList' => 'Segment'];

    public static function make(int $status, string $name, string $message, array $headers = []): JsonResponse
    {
        return response()->json([
            'statusCode' => $status,
            'name' => $name,
            'message' => $message,
        ], $status, $headers);
    }

    public static function isApiRequest(Request $request): bool
    {
        foreach (self::RESOURCES as $resource) {
            if ($request->is($resource, $resource.'/*')) {
                return true;
            }
        }

        return $request->is('v1/*');
    }

    /** "Contact not found" for a missing record, otherwise the reason given to abort(404). */
    public static function notFound(Throwable $e): JsonResponse
    {
        $missing = $e instanceof ModelNotFoundException ? $e : $e->getPrevious();
        $message = $missing instanceof ModelNotFoundException
            ? (self::LABELS[class_basename($missing->getModel())] ?? class_basename($missing->getModel())).' not found'
            : $e->getMessage();

        return self::make(404, 'not_found', $message ?: 'Not found');
    }
}
