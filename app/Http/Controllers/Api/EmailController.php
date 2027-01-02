<?php

namespace App\Http\Controllers\Api;

use App\Http\ApiError;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\Email;
use App\Models\EmailAttempt;
use App\Services\EmailIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmailController extends Controller
{
    public function __construct(private readonly EmailIntake $intake) {}

    public function store(Request $request): JsonResponse
    {
        $data = $this->intake->normalize($this->withHeaders($request, $request->json()->all()));
        $email = $this->intake->create($data, $this->key($request), $this->idempotencyKey($request), $request->header('X-Route'));

        return response()->json(['id' => $email->id]);
    }

    public function batch(Request $request): JsonResponse
    {
        $items = $request->json()->all();
        if (! array_is_list($items) || $items === []) {
            throw ValidationException::withMessages(['body' => 'The request body must be a non-empty array of emails.']);
        }
        if (count($items) > 100) {
            throw ValidationException::withMessages(['body' => 'A batch can contain at most 100 emails.']);
        }

        // Validate everything first so a bad item rejects the whole batch.
        $normalized = [];
        foreach ($items as $i => $item) {
            $normalized[] = $this->intake->normalize($this->withHeaders($request, is_array($item) ? $item : []), (string) $i);
        }

        $key = $this->key($request);
        $base = $this->idempotencyKey($request);
        $route = $request->header('X-Route');

        $ids = [];
        foreach ($normalized as $i => $data) {
            $email = $this->intake->create($data, $key, $base !== null ? "{$base}:{$i}" : null, $route);
            $ids[] = ['id' => $email->id];
        }

        return response()->json(['data' => $ids]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = min(100, max(1, (int) $request->query('limit', 20)));

        $query = $this->key($request)->visibleEmails()->with(['provider', 'routingRule'])->orderByDesc('created_at')->orderByDesc('id');
        if ($status = $request->query('status')) {
            if (! in_array($status, Email::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => 'Invalid `status`. Use one of: '.implode(', ', Email::STATUSES).'.']);
            }
            $query->where('status', $status);
        }
        if ($after = $request->query('after')) {
            $cursor = Str::isUuid($after) ? $this->key($request)->visibleEmails()->find($after) : null;
            if ($cursor) {
                // The id breaks the tie: a batch stores many emails in the same second.
                $query->whereRaw('(created_at, id) < (?, ?)', [$cursor->getRawOriginal('created_at'), $cursor->id]);
            }
        }

        $rows = $query->limit($limit + 1)->get();

        return response()->json([
            'object' => 'list',
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map(fn (Email $e) => $this->present($e, false))->values(),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->present($this->find($request, $id)));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $email = $this->find($request, $id);
        $at = $this->intake->parseSchedule((string) $request->json('scheduled_at', ''));

        if ($email->status !== 'scheduled') {
            return ApiError::make(422, 'validation_error', 'Only scheduled emails can be updated.');
        }
        if (! $at || ! $at->isFuture()) {
            return ApiError::make(422, 'validation_error', 'Invalid `scheduled_at` field. It must be a date in the future.');
        }

        $email->forceFill(['scheduled_at' => $at])->save();
        $this->intake->dispatch($email);

        return response()->json(['object' => 'email', 'id' => $email->id]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $email = $this->find($request, $id);

        if ($email->status !== 'scheduled') {
            return ApiError::make(422, 'validation_error', 'Only scheduled emails can be canceled.');
        }

        $email->forceFill(['status' => 'canceled'])->save();

        return response()->json(['object' => 'email', 'id' => $email->id]);
    }

    public function retry(Request $request, string $id): JsonResponse
    {
        $email = $this->find($request, $id);
        $body = $request->json()->all();

        // Without these fields the email keeps its provider or route; null sends it back to the routing rules.
        $chosen = array_key_exists('provider', $body) || array_key_exists('route', $body);
        $delivery = $chosen ? $this->intake->delivery($body['provider'] ?? null, $body['route'] ?? null) : null;

        if (! $this->intake->retry($email, $delivery)) {
            return ApiError::make(422, 'validation_error', 'Only failed emails can be retried.');
        }

        return response()->json(['object' => 'email', 'id' => $email->id]);
    }

    /** Every provider that was tried, oldest first. */
    public function attempts(Request $request, string $id): JsonResponse
    {
        $attempts = $this->find($request, $id)->attemptLogs()->with('provider')->get();

        return response()->json([
            'object' => 'list',
            'data' => $attempts->map(fn (EmailAttempt $a) => [
                'object' => 'attempt',
                'provider' => $a->provider?->name,
                'status' => $a->status,
                'error_code' => $a->error_code,
                'error_message' => $a->error_message,
                'duration_ms' => $a->duration_ms,
                'created_at' => $a->created_at?->format('Y-m-d H:i:s.uP'),
            ]),
        ]);
    }

    /** X-Provider is the `provider` field for clients that cannot add fields, such as the Resend SDKs. The body wins. */
    private function withHeaders(Request $request, array $data): array
    {
        if (blank($data['provider'] ?? null) && blank($data['route'] ?? null) && filled($provider = $request->header('X-Provider'))) {
            $data['provider'] = $provider;
        }

        return $data;
    }

    private function present(Email $e, bool $full = true): array
    {
        $out = [
            'object' => 'email',
            'id' => $e->id,
            'to' => $e->to,
            'from' => $e->from,
            'created_at' => $e->created_at?->format('Y-m-d H:i:s.uP'),
            'subject' => $e->subject,
            'bcc' => $e->bcc,
            'cc' => $e->cc,
            'reply_to' => $e->reply_to,
            'last_event' => $e->lastEvent(),
            'scheduled_at' => $e->scheduled_at?->toIso8601String(),
            // Extensions beyond the Resend schema:
            'status' => $e->status,
            'provider' => $e->provider?->name,
            'route' => $e->routingRule?->name,
            'provider_message_id' => $e->provider_message_id,
            'attempts' => $e->attempts,
            'sent_at' => $e->sent_at?->toIso8601String(),
            'failed_reason' => $e->failed_reason,
        ];

        if ($full) {
            $out['html'] = $e->html;
            $out['text'] = $e->text;
            $out['tags'] = $e->tags;
        }

        return $out;
    }

    private function find(Request $request, string $id): Email
    {
        if (! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            abort(404, 'Email not found');
        }

        return $this->key($request)->visibleEmails()->with(['provider', 'routingRule'])->findOrFail($id);
    }

    private function key(Request $request): ApiKey
    {
        return $request->attributes->get('api_key');
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');

        return $key !== null && $key !== '' ? mb_substr($key, 0, 255) : null;
    }
}
