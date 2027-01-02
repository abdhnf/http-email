<?php

namespace App\Services;

use App\Broadcasts\TemplateRenderer;
use App\Jobs\SendEmailJob;
use App\Models\ApiKey;
use App\Models\Email;
use App\Models\Provider;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\Template;
use App\Support\Address;
use App\Support\SafeFetcher;
use App\Support\SafeFetchException;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Validates Resend-style payloads, stores them and queues delivery.
 */
class EmailIntake
{
    public const MAX_RECIPIENTS = 50;

    public const MAX_ATTACHMENT_BYTES = 40 * 1024 * 1024;

    /**
     * Validate and normalise one payload. $prefix is used for batch error paths ("0.to").
     *
     * @throws ValidationException
     */
    public function normalize(array $data, string $prefix = ''): array
    {
        $data = $this->applyDelivery($this->applyTemplate($data, $prefix), $prefix);
        $data['from'] ??= Setting::get('default_from');
        foreach (['to', 'cc', 'bcc', 'reply_to'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = [$data[$field]];
            }
        }

        $v = Validator::make($data, [
            'from' => ['required', 'string', 'max:320'],
            'to' => ['required', 'array', 'min:1'],
            'to.*' => ['required', 'string', 'max:320'],
            'cc' => ['nullable', 'array'],
            'cc.*' => ['string', 'max:320'],
            'bcc' => ['nullable', 'array'],
            'bcc.*' => ['string', 'max:320'],
            'reply_to' => ['nullable', 'array'],
            'reply_to.*' => ['string', 'max:320'],
            'subject' => ['required', 'string', 'max:998'],
            'html' => ['nullable', 'string', 'required_without:text'],
            'text' => ['nullable', 'string', 'required_without:html'],
            'headers' => ['nullable', 'array'],
            'headers.*' => ['nullable', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*.name' => ['required', 'string', 'max:256'],
            'tags.*.value' => ['nullable', 'string', 'max:256'],
            'attachments' => ['nullable', 'array'],
            'attachments.*.filename' => ['nullable', 'string', 'max:255'],
            'attachments.*.content' => ['nullable', 'string', 'required_without:attachments.*.path'],
            'attachments.*.path' => ['nullable', 'url', 'required_without:attachments.*.content'],
            'attachments.*.content_type' => ['nullable', 'string', 'max:255'],
            'attachments.*.content_id' => ['nullable', 'string', 'max:255'],
            'scheduled_at' => ['nullable', 'string'],
        ], [
            'html.required_without' => 'Missing `html` or `text` field.',
            'text.required_without' => 'Missing `html` or `text` field.',
        ]);

        $v->after(function ($v) use ($data) {
            $count = count($data['to'] ?? []) + count($data['cc'] ?? []) + count($data['bcc'] ?? []);
            if ($count > self::MAX_RECIPIENTS) {
                $v->errors()->add('to', 'Too many recipients. Maximum is '.self::MAX_RECIPIENTS.'.');
            }
            foreach (['from' => [$data['from'] ?? null], 'to' => $data['to'] ?? [], 'cc' => $data['cc'] ?? [], 'bcc' => $data['bcc'] ?? [], 'reply_to' => $data['reply_to'] ?? []] as $field => $list) {
                foreach ((array) $list as $address) {
                    if (is_string($address) && ! Address::isValid($address)) {
                        $v->errors()->add($field, "Invalid `{$field}` field. The email address needs to follow the `email@example.com` or `Name <email@example.com>` format.");
                        break;
                    }
                }
            }
            if (! empty($data['scheduled_at']) && $this->parseSchedule($data['scheduled_at']) === null) {
                $v->errors()->add('scheduled_at', 'Invalid `scheduled_at` field. Use an ISO 8601 date or a phrase like "in 1 hour".');
            }
        });

        if ($v->fails()) {
            $errors = $v->errors()->toArray();
            if ($prefix !== '') {
                $errors = collect($errors)->mapWithKeys(fn ($m, $k) => ["{$prefix}.{$k}" => $m])->all();
            }
            throw ValidationException::withMessages($errors);
        }

        $data['scheduled_at'] = ! empty($data['scheduled_at']) ? $this->parseSchedule($data['scheduled_at']) : null;

        return $data;
    }

    private function applyDelivery(array $data, string $prefix): array
    {
        $delivery = $this->delivery($data['provider'] ?? null, $data['route'] ?? null, $prefix);
        unset($data['provider'], $data['route']);

        return ['delivery' => $delivery] + $data;
    }

    /**
     * Resolve `provider` or `route` (an id or a name); neither means the routing rules. Checked here rather than
     * while sending, so a typing mistake is an error for the caller and not an email that left through something else.
     *
     * @return array{provider_id: ?int, route: ?string}
     *
     * @throws ValidationException
     */
    public function delivery(mixed $provider, mixed $route, string $prefix = ''): array
    {
        $delivery = ['provider_id' => null, 'route' => null];
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([($prefix !== '' ? "{$prefix}." : '').$field => $message]);

        if (filled($provider) && filled($route)) {
            $fail('provider', 'Use either `provider` or `route`, not both.');
        }

        foreach (['provider' => [Provider::class, $provider], 'route' => [RoutingRule::class, $route]] as $field => [$model, $reference]) {
            if (blank($reference)) {
                continue;
            }
            if (! is_string($reference) && ! is_int($reference)) {
                $fail($field, "Invalid `{$field}` field. It must be the name or id of a {$field}.");
            }

            $found = $this->activeByReference($model, is_int($reference) ? $reference : trim($reference));
            if ($found->isEmpty()) {
                $fail($field, "Invalid `{$field}` field. There is no active {$field} with this name or id.");
            }
            if ($found->count() > 1) {
                $fail($field, "Invalid `{$field}` field. More than one {$field} has this name, use the id instead.");
            }

            $id = $found->first()->id;
            $delivery = $field === 'provider' ? ['provider_id' => $id, 'route' => null] : ['provider_id' => null, 'route' => (string) $id];
        }

        return $delivery;
    }

    /** A number is an id. In text a name wins over an id, and case does not matter, as in the X-Route header. */
    private function activeByReference(string $model, string|int $reference): Collection
    {
        $active = $model::where('is_active', true)->get();
        $named = is_int($reference) ? collect() : $active->filter(fn ($m) => strcasecmp($m->name, $reference) === 0);

        return $named->isNotEmpty() ? $named : $active->filter(fn ($m) => (string) $m->id === (string) $reference);
    }

    /**
     * Replace {"template": {"id", "variables"}} with the rendered subject and body. A subject in the payload wins.
     *
     * @throws ValidationException
     */
    private function applyTemplate(array $data, string $prefix): array
    {
        $reference = $data['template'] ?? null;
        unset($data['template']);
        if ($reference === null) {
            return $data;
        }

        $fail = fn (string $message) => throw ValidationException::withMessages([($prefix !== '' ? "{$prefix}." : '').'template' => $message]);

        $id = is_array($reference) ? ($reference['id'] ?? null) : null;
        if ((! is_string($id) && ! is_int($id)) || $id === '') {
            $fail('Invalid `template` field. It must be an object with the `id` of a template.');
        }
        if (filled($data['html'] ?? null) || filled($data['text'] ?? null)) {
            $fail('Use either `template` or `html` and `text`, not both.');
        }

        $variables = $reference['variables'] ?? [];
        if (! is_array($variables) || array_filter($variables, fn ($value) => $value !== null && ! is_scalar($value)) !== []) {
            $fail('Invalid `template.variables` field. It must be an object of names and text or numbers.');
        }

        $template = Template::resolve((string) $id) ?? $fail('Template not found.');
        $ownSubject = filled($data['subject'] ?? null);
        $email = app(TemplateRenderer::class)->render($ownSubject ? '' : (string) $template->subject, $template->html, $template->text, $variables);

        // A blank in the middle of a sentence is worse than an error the caller can fix.
        if ($email->missing !== []) {
            $fail('Missing template variables: '.implode(', ', $email->missing).'.');
        }

        $data['subject'] = $ownSubject ? $data['subject'] : $email->subject;
        $data['html'] = $email->html;
        $data['text'] = $email->text;

        return $data;
    }

    /**
     * Store a normalised payload and queue it. Returns the existing email when
     * the idempotency key was seen before for this API key.
     *
     * @param  array{mailbox_id?: int, thread_id?: ?int, sent_by_user_id?: int, inbox_mode?: string}  $mailbox  set for mail sent from the inbox
     * @param  list<UploadedFile>  $uploads  attached in the dashboard; stored as files, never held in memory
     */
    public function create(array $data, ?ApiKey $key = null, ?string $idempotencyKey = null, ?string $forcedRoute = null, array $mailbox = [], array $uploads = []): Email
    {
        if ($idempotencyKey !== null) {
            $existing = $this->findIdempotent($key, $idempotencyKey);
            if ($existing) {
                return $existing;
            }
        }

        try {
            return $this->store($data, $key, $idempotencyKey, $forcedRoute, $mailbox, $uploads);
        } catch (UniqueConstraintViolationException $e) {
            // Two concurrent requests with the same Idempotency-Key: the other one won.
            return $this->findIdempotent($key, $idempotencyKey) ?? throw $e;
        }
    }

    private function findIdempotent(?ApiKey $key, ?string $idempotencyKey): ?Email
    {
        return Email::where('api_key_id', $key?->id)->where('idempotency_key', $idempotencyKey)->first();
    }

    private function store(array $data, ?ApiKey $key, ?string $idempotencyKey, ?string $forcedRoute, array $mailbox, array $uploads): Email
    {
        $attachments = $this->resolveAttachments($data['attachments'] ?? []);
        $size = array_sum(array_map(fn ($a) => strlen($a['content']), $attachments)) + array_sum(array_map(fn (UploadedFile $f) => (int) $f->getSize(), $uploads));
        if ($size > self::MAX_ATTACHMENT_BYTES) {
            throw ValidationException::withMessages(['attachments' => 'Attachments exceed the 40MB limit.']);
        }
        $scheduled = $data['scheduled_at'] && $data['scheduled_at']->isFuture() ? $data['scheduled_at'] : null;

        $email = DB::transaction(function () use ($data, $key, $idempotencyKey, $forcedRoute, $mailbox, $attachments, $uploads, $scheduled) {
            $email = Email::create([
                'api_key_id' => $key?->id,
                'from' => $data['from'],
                'to' => array_values($data['to']),
                'cc' => isset($data['cc']) ? array_values($data['cc']) : null,
                'bcc' => isset($data['bcc']) ? array_values($data['bcc']) : null,
                'reply_to' => isset($data['reply_to']) ? array_values($data['reply_to']) : null,
                'subject' => $data['subject'],
                'html' => $data['html'] ?? null,
                'text' => $data['text'] ?? null,
                'headers' => $data['headers'] ?? null,
                'tags' => isset($data['tags']) ? array_values(array_map(fn ($t) => ['name' => $t['name'], 'value' => (string) ($t['value'] ?? '')], $data['tags'])) : null,
                'status' => $scheduled ? 'scheduled' : 'queued',
                'scheduled_at' => $scheduled,
                'forced_route' => $data['delivery']['route'] ?? (isset($data['delivery']['provider_id']) ? null : $forcedRoute),
                'forced_provider_id' => $data['delivery']['provider_id'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'mailbox_id' => $mailbox['mailbox_id'] ?? null,
                'thread_id' => $mailbox['thread_id'] ?? null,
                'sent_by_user_id' => $mailbox['sent_by_user_id'] ?? null,
                'inbox_mode' => $mailbox['inbox_mode'] ?? null,
            ]);

            $name = fn (int $i, string $filename) => "{$i}-".Str::slug(Str::limit(pathinfo($filename, PATHINFO_FILENAME), 100, '')).'.'.(preg_replace('/[^A-Za-z0-9]+/', '', pathinfo($filename, PATHINFO_EXTENSION)) ?: 'bin');

            foreach ($attachments as $i => $a) {
                $path = "attachments/{$email->id}/".$name($i, $a['filename']);
                Storage::disk('local')->put($path, $a['content']);
                $email->attachments()->create([
                    'filename' => $a['filename'],
                    'content_type' => $a['content_type'],
                    'content_id' => $a['content_id'],
                    'path' => $path,
                    'size' => strlen($a['content']),
                ]);
            }

            foreach (array_values($uploads) as $i => $file) {
                $filename = mb_substr($file->getClientOriginalName(), -255);
                $email->attachments()->create([
                    'filename' => $filename,
                    'content_type' => $file->getMimeType(),
                    'path' => $file->storeAs("attachments/{$email->id}", $name(count($attachments) + $i, $filename), 'local'),
                    'size' => (int) $file->getSize(),
                ]);
            }

            return $email;
        });

        $this->dispatch($email);

        return $email;
    }

    /**
     * Queue a failed email again. Claimed in one statement, so two calls at once cannot send it twice.
     *
     * @param  array{provider_id: ?int, route: ?string}|null  $delivery  from delivery(); null keeps what was chosen before
     * @return bool false when the email has not failed
     */
    public function retry(Email $email, ?array $delivery = null): bool
    {
        $claimed = Email::whereKey($email->id)->where('status', 'failed')->update(
            ['status' => 'queued', 'failed_reason' => null, 'scheduled_at' => null]
            + ($delivery === null ? [] : ['forced_provider_id' => $delivery['provider_id'], 'forced_route' => $delivery['route']])
        );
        if ($claimed === 0) {
            return false;
        }
        $this->dispatch($email->refresh());

        return true;
    }

    public function dispatch(Email $email): void
    {
        $job = new SendEmailJob($email->id);
        if ($email->scheduled_at && $email->scheduled_at->isFuture()) {
            $job->delay($email->scheduled_at);
        }
        dispatch($job)->afterCommit();
    }

    /** Always UTC: the offset of a date such as 09:00+07:00 would be lost when it is stored. */
    public function parseSchedule(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if (preg_match('/^in\s+(.+)$/i', $value, $m)) {
            $value = '+'.preg_replace(['/\bmins?\b/i', '/\bhrs?\b/i', '/\bsecs?\b/i'], ['minutes', 'hours', 'seconds'], $m[1]);
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Decode base64 content or download `path` URLs.
     *
     * @return list<array{filename: string, content: string, content_type: ?string, content_id: ?string}>
     *
     * @throws ValidationException
     */
    private function resolveAttachments(array $attachments): array
    {
        $out = [];
        $total = 0;

        foreach (array_values($attachments) as $i => $a) {
            if (! empty($a['content'])) {
                $content = base64_decode($a['content'], true);
                if ($content === false) {
                    throw ValidationException::withMessages(["attachments.{$i}.content" => 'Attachment content must be base64 encoded.']);
                }
            } else {
                try {
                    $fetched = app(SafeFetcher::class)->fetch($a['path'], max(0, self::MAX_ATTACHMENT_BYTES - $total));
                } catch (SafeFetchException $e) {
                    throw ValidationException::withMessages(["attachments.{$i}.path" => $e->getMessage()]);
                }
                $content = $fetched['body'];
                $a['content_type'] ??= $fetched['content_type'];
            }

            $total += strlen($content);
            if ($total > self::MAX_ATTACHMENT_BYTES) {
                throw ValidationException::withMessages(['attachments' => 'Attachments exceed the 40MB limit.']);
            }

            $filename = $a['filename'] ?? (isset($a['path']) ? basename(parse_url($a['path'], PHP_URL_PATH) ?: '') : '') ?: "attachment-{$i}";

            $out[] = [
                'filename' => $filename,
                'content' => $content,
                'content_type' => $a['content_type'] ?? null,
                'content_id' => $a['content_id'] ?? null,
            ];
        }

        return $out;
    }
}
