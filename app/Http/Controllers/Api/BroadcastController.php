<?php

namespace App\Http\Controllers\Api;

use App\Broadcasts\BroadcastLauncher;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\Template;
use App\Services\EmailIntake;
use App\Support\Address;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BroadcastController extends ResourceController
{
    /** Has to be spelled out, so a forgotten segment never mails the whole address book. */
    private const EVERYONE = 'all';

    public function __construct(private readonly BroadcastLauncher $launcher, private readonly EmailIntake $intake) {}

    public function index(Request $request): JsonResponse
    {
        $query = Broadcast::with('provider');
        if (filled($status = $request->query('status'))) {
            if (! in_array($status, Broadcast::STATUSES, true)) {
                $this->fail('status', 'Invalid `status`. Use one of: '.implode(', ', Broadcast::STATUSES).'.');
            }
            $query->where('status', $status);
        }

        return $this->page($request, $query, fn (Broadcast $b) => $this->present($b, false));
    }

    /** Creates a draft. With "send": true it starts right away, or at `scheduled_at`. */
    public function store(Request $request): JsonResponse
    {
        $body = $this->body($request);
        $send = ($body['send'] ?? false) === true;
        if (! $send && filled($body['scheduled_at'] ?? null)) {
            $this->fail('scheduled_at', 'Add "send": true to schedule the broadcast, or pass `scheduled_at` to /broadcasts/{id}/send.');
        }

        $at = $this->schedule($body);
        $attributes = $this->attributes($body);

        $broadcast = DB::transaction(function () use ($attributes, $send, $at) {
            $broadcast = Broadcast::create($attributes);
            if ($send) {
                $this->start($broadcast, $at);
            }

            return $broadcast;
        });

        return response()->json($this->receipt($broadcast));
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->present($this->find($id)));
    }

    public function send(Request $request, string $id): JsonResponse
    {
        $at = $this->schedule($this->body($request));

        return $this->change($id, ['draft'], 'Only a draft can be sent.', fn (Broadcast $b) => $this->start($b, $at));
    }

    public function pause(string $id): JsonResponse
    {
        return $this->change($id, ['running'], 'Only a running broadcast can be paused.', $this->launcher->pause(...));
    }

    public function resume(string $id): JsonResponse
    {
        return $this->change($id, ['paused'], 'Only a paused broadcast can be resumed.', $this->launcher->resume(...));
    }

    public function cancel(string $id): JsonResponse
    {
        return $this->change($id, ['draft', 'scheduled', 'running', 'paused'], 'This broadcast has already ended.', $this->launcher->cancel(...));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->change($id, ['draft'], 'Only a draft can be deleted.', fn (Broadcast $b) => $b->delete());

        return response()->json(['object' => 'broadcast', 'id' => $id, 'deleted' => true]);
    }

    /** Locks the row while its status is checked, so two calls at once cannot send a broadcast twice. */
    private function change(string $id, array $from, string $refusal, callable $action): JsonResponse
    {
        $this->find($id);

        return DB::transaction(function () use ($id, $from, $refusal, $action) {
            $broadcast = Broadcast::lockForUpdate()->findOrFail($id);
            if (! in_array($broadcast->status, $from, true)) {
                $this->fail('status', $refusal." Its status is {$broadcast->status}.");
            }
            $action($broadcast);

            return response()->json($this->receipt($broadcast));
        });
    }

    private function start(Broadcast $broadcast, ?CarbonImmutable $at): void
    {
        $audience = Contact::subscribed()
            ->when($broadcast->contact_list_id, fn ($q, $list) => $q->whereHas('lists', fn ($q) => $q->where('contact_lists.id', $list)));
        if (! $audience->exists()) {
            $this->fail('segment_id', 'This segment has no subscribed contacts.');
        }

        $broadcast->scheduled_at = $at;
        $this->launcher->start($broadcast);
    }

    private function schedule(array $body): ?CarbonImmutable
    {
        if (blank($body['scheduled_at'] ?? null)) {
            return null;
        }

        $at = is_string($body['scheduled_at']) ? $this->intake->parseSchedule($body['scheduled_at']) : null;
        if (! $at?->isFuture()) {
            $this->fail('scheduled_at', 'Invalid `scheduled_at` field. It must be a date in the future.');
        }

        return $at;
    }

    private function attributes(array $body): array
    {
        $template = null;
        if (filled($body['template_id'] ?? null)) {
            $template = is_scalar($body['template_id']) ? Template::resolve((string) $body['template_id']) : null;
            $template ?? $this->fail('template_id', 'Template not found.');
            if (filled($body['html'] ?? null) || filled($body['text'] ?? null)) {
                $this->fail('template_id', 'Use either `template_id` or `html` and `text`, not both.');
            }
            $body['subject'] ??= $template->subject;
            $body['html'] = $template->html;
            $body['text'] = $template->text;
        }

        $body['from'] ??= Setting::get('default_from');
        // audience_id is the older name of segment_id in Resend's SDKs.
        $body['segment_id'] ??= $body['audience_id'] ?? null;
        if (is_string($body['reply_to'] ?? null)) {
            $body['reply_to'] = [$body['reply_to']];
        }

        $address = fn (string $attribute, mixed $value, \Closure $fail) => is_string($value) && Address::isValid($value)
            ? null
            : $fail('Invalid `'.explode('.', $attribute)[0].'` field. The email address needs to follow the `email@example.com` or `Name <email@example.com>` format.');

        $data = Validator::make($body, [
            'name' => ['nullable', 'string', 'max:120'],
            'segment_id' => ['required'],
            'from' => ['required', 'max:320', $address],
            'reply_to' => ['nullable', 'array', 'max:10'],
            'reply_to.*' => [$address],
            'subject' => ['required', 'string', 'max:998'],
            'html' => ['nullable', 'string', 'required_without:text'],
            'text' => ['nullable', 'string', 'required_without:html'],
            'per_minute' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ], [
            'segment_id.required' => 'Missing `segment_id` field. Use "all" to reach every subscribed contact.',
            'html.required_without' => 'Missing `html` or `text` field.',
            'text.required_without' => 'Missing `html` or `text` field.',
        ])->validate();

        $segment = $data['segment_id'];
        $delivery = $this->intake->delivery($body['provider'] ?? null, $body['route'] ?? null);

        return [
            'name' => trim((string) ($data['name'] ?? '')) ?: mb_substr(trim($data['subject']), 0, 120),
            'status' => 'draft',
            'channel' => 'email',
            'template_id' => $template?->id,
            'subject' => trim($data['subject']),
            'html' => $data['html'] ?? null,
            'text' => $data['text'] ?? null,
            'contact_list_id' => $segment === self::EVERYONE ? null : $this->segment(is_scalar($segment) ? (string) $segment : '')->id,
            'from' => trim($data['from']),
            'reply_to' => ($data['reply_to'] ?? []) ?: null,
            'route' => $delivery['route'] !== null ? RoutingRule::whereKey($delivery['route'])->value('name') : null,
            'provider_id' => $delivery['provider_id'],
            'per_minute' => $data['per_minute'] ?? null,
            'window' => (int) Setting::get('broadcast_window') ?: 300,
        ];
    }

    private function receipt(Broadcast $b): array
    {
        return ['object' => 'broadcast', 'id' => $b->id, 'status' => $b->status];
    }

    private function present(Broadcast $b, bool $full = true): array
    {
        $out = [
            'object' => 'broadcast',
            'id' => $b->id,
            'name' => $b->name,
            'segment_id' => $b->contact_list_id !== null ? (string) $b->contact_list_id : null,
            'status' => $b->status,
            'from' => $b->from,
            'subject' => $b->subject,
            'reply_to' => $b->reply_to,
            'route' => $b->route,
            'provider' => $b->provider?->name,
            'counts' => ['total' => $b->total, 'sent' => $b->sent, 'failed' => $b->failed, 'skipped' => $b->skipped],
            'created_at' => $this->time($b->created_at),
            'scheduled_at' => $this->time($b->scheduled_at),
            'started_at' => $this->time($b->started_at),
            'finished_at' => $this->time($b->finished_at),
        ];

        return $full ? $out + ['html' => $b->html, 'text' => $b->text] : $out;
    }

    private function find(string $id): Broadcast
    {
        return $this->byId(Broadcast::query(), $id) ?? abort(404, 'Broadcast not found');
    }
}
