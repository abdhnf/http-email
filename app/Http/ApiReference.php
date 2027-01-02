<?php

namespace App\Http;

use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\Email;
use Illuminate\Support\Str;

/**
 * The public API, described once. The docs page and the OpenAPI file are both built from this list, and
 * ApiReferenceTest compares it with routes/api.php and sends every example, so add new endpoints here too.
 *
 * Fields are [name, type, description, required]. Types: string, integer, boolean, object, array, string[],
 * and combinations such as "string | string[]". `variants` are more request examples, by title.
 */
final class ApiReference
{
    /** Ids used in the examples. */
    public const EMAIL = '01a2b560-3262-73eb-8fe2-09c756372c67';

    public const BROADCAST = '01a2b561-7d10-7a42-9c3e-5b1f0e6a2d84';

    private const PAGING = [
        ['limit', 'integer', 'Records per page, 1 to 100. The default is 20.'],
        ['after', 'string', 'The id of the last record you have. Use it while has_more is true.'],
    ];

    private const TIME = '2026-12-27 09:00:00.000000+00:00';

    /** @return array<string, array{title: string, key: string, description: string, endpoints: list<array>}> */
    public static function groups(): array
    {
        return [
            'emails' => [
                'title' => 'Emails',
                'description' => 'Send, follow and correct single emails. The sending endpoints work with every key, the others need email access or full access. A key sees only the emails it sent: an email from another key or from the dashboard answers 404, unless the key was created with Read all emails.',
                'endpoints' => self::emails(),
            ],
            'routing' => [
                'title' => 'Routing',
                'description' => 'How an email leaves. Without a choice the routing rules decide. With provider it goes straight to that provider, without routing and without a fallback. With route it starts with the providers of that route. You can pass either when you send, retry or create a broadcast. Both are set up in the dashboard.',
                'endpoints' => self::routing(),
            ],
            'templates' => [
                'title' => 'Templates',
                'description' => 'The templates of the dashboard. Variables are written as {{ name }}. Wherever an endpoint takes a template id, its name works too.',
                'endpoints' => self::templates(),
            ],
            'contacts' => [
                'title' => 'Contacts',
                'description' => 'People a broadcast can reach. Address them by id or by email, for example /contacts/raka@example.com.',
                'endpoints' => self::contacts(),
            ],
            'segments' => [
                'title' => 'Segments',
                'description' => 'Groups of contacts, shown as lists in the dashboard. A contact can be in many.',
                'endpoints' => self::segments(),
            ],
            'broadcasts' => [
                'title' => 'Broadcasts',
                'description' => 'One message to every subscribed contact of a segment. Create a draft first and send it as a second step: repeating the send call is safe, repeating a create with "send": true mails everybody twice.',
                'endpoints' => self::broadcasts(),
            ],
        ];
    }

    /** What each kind of key may call, by the middleware ability of the route. */
    public static function access(string $key): string
    {
        return ['send' => 'Any key', 'read' => 'Email access', 'full' => 'Full access'][$key];
    }

    /** A request that can be pasted into a terminal. */
    public static function curl(string $base, array $endpoint): string
    {
        $path = strtr($endpoint['path'], $endpoint['ids'] ?? []);
        $lines = [($endpoint['method'] === 'GET' ? 'curl ' : "curl -X {$endpoint['method']} ").$base.$path, '-H "Authorization: Bearer re_your_key"'];
        if (isset($endpoint['example'])) {
            $lines[] = '-H "Content-Type: application/json"';
            $lines[] = "-d '".str_replace("\n", "\n  ", self::json($endpoint['example']))."'";
        }

        return implode(" \\\n  ", $lines);
    }

    public static function json(array $value): string
    {
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // Two spaces instead of four, to keep lines short on a phone.
        return preg_replace_callback('/^( {4})+/m', fn ($m) => str_repeat('  ', intdiv(strlen($m[0]), 4)), $json);
    }

    /** OpenAPI 3.1 document for code generators, Postman, Insomnia and the like. */
    public static function openApi(): array
    {
        $paths = [];
        foreach (self::groups() as $group) {
            foreach ($group['endpoints'] as $endpoint) {
                $method = strtolower($endpoint['method']);
                $operation = [
                    'operationId' => $method.str_replace(' ', '', ucwords(trim(preg_replace('/[^a-z]+/i', ' ', $endpoint['path'])))),
                    'tags' => [$group['title']],
                    'summary' => $endpoint['summary'],
                    'description' => trim(($endpoint['note'] ?? '').' Key: '.self::access($endpoint['key']).'.'),
                ];

                preg_match_all('/\{(\w+)\}/', $endpoint['path'], $names);
                $parameters = [
                    ...array_map(fn ($name) => ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], $names[1]),
                    ...array_map(fn ($f) => ['name' => $f[0], 'in' => 'query', 'description' => $f[2], 'schema' => self::schema($f[1])], $endpoint['query'] ?? []),
                    ...array_map(fn ($f) => ['name' => $f[0], 'in' => 'header', 'description' => $f[2], 'schema' => ['type' => 'string']], $endpoint['headers'] ?? []),
                ];
                if ($parameters !== []) {
                    $operation['parameters'] = $parameters;
                }

                if (isset($endpoint['body'])) {
                    $schema = ['type' => 'object', 'properties' => (object) collect($endpoint['body'])
                        ->mapWithKeys(fn ($f) => [$f[0] => self::schema($f[1]) + ['description' => $f[2]]])->all()];
                    $required = array_column(array_filter($endpoint['body'], fn ($f) => $f[3] ?? false), 0);
                    if ($required !== []) {
                        $schema['required'] = $required;
                    }
                    if ($endpoint['list'] ?? false) {
                        $schema = ['type' => 'array', 'maxItems' => 100, 'items' => $schema];
                    }
                    $operation['requestBody'] = [
                        'required' => $required !== [],
                        'content' => ['application/json' => ['schema' => $schema] + self::openApiExamples($endpoint)],
                    ];
                }

                $operation['responses'] = [
                    '200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => ['type' => 'object'], 'example' => $endpoint['response']]]],
                    'default' => ['$ref' => '#/components/responses/Error'],
                ];
                $paths[$endpoint['path']][$method] = $operation;
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => config('app.name').' API', 'version' => '1', 'description' => 'Resend-compatible email API.'],
            'servers' => [['url' => rtrim(config('app.url'), '/')]],
            'security' => [['apiKey' => []]],
            'tags' => array_values(array_map(fn ($g) => ['name' => $g['title'], 'description' => $g['description']], self::groups())),
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['apiKey' => ['type' => 'http', 'scheme' => 'bearer']],
                'schemas' => ['Error' => [
                    'type' => 'object',
                    'required' => ['statusCode', 'name', 'message'],
                    'properties' => ['statusCode' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'message' => ['type' => 'string']],
                ]],
                'responses' => ['Error' => ['description' => 'Error', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]]],
            ],
        ];
    }

    private static function openApiExamples(array $endpoint): array
    {
        if (isset($endpoint['variants'])) {
            $all = [$endpoint['summary'] => $endpoint['example']] + $endpoint['variants'];

            return ['examples' => collect($all)->mapWithKeys(fn ($value, $title) => [Str::slug($title) => ['summary' => $title, 'value' => $value]])->all()];
        }

        return isset($endpoint['example']) ? ['example' => $endpoint['example']] : [];
    }

    private static function schema(string $type): array
    {
        $types = array_map(fn (string $t) => match ($t) {
            'string[]' => ['type' => 'array', 'items' => ['type' => 'string']],
            'array' => ['type' => 'array', 'items' => ['type' => 'object']],
            default => ['type' => $t],
        }, explode(' | ', $type));

        return count($types) === 1 ? $types[0] : ['anyOf' => $types];
    }

    private static function emails(): array
    {
        $body = [
            ['from', 'string', 'Sender, "email@x.com" or "Name <email@x.com>". Falls back to the default from address.'],
            ['to', 'string | string[]', 'Recipients. Up to 50 across to, cc and bcc.', true],
            ['subject', 'string', 'Required, unless the template has one.'],
            ['html', 'string', 'HTML body. Send html, text or both, or a template.'],
            ['text', 'string', 'Plain-text body.'],
            ['template', 'object', '{id, variables}. Replaces html and text. Every variable the template uses must be given.'],
            ['provider', 'string', 'Name or id. Only this provider is used: when it cannot send, the email waits, retries or fails, and never leaves through another one.'],
            ['route', 'string', 'Name or id. Its providers are tried first, in the order of the route. The others follow only when all of them fail. Not together with provider.'],
            ['cc', 'string | string[]', 'Copies.'],
            ['bcc', 'string | string[]', 'Hidden copies.'],
            ['reply_to', 'string | string[]', 'Where answers go.'],
            ['headers', 'object', 'Custom headers, e.g. {"X-Entity-Ref-ID": "123"}.'],
            ['attachments', 'array', '{filename, content (base64) or path (URL), content_type, content_id}. 40MB total.'],
            ['tags', 'array', '{name, value}. Usable as a routing condition.'],
            ['scheduled_at', 'string', 'ISO 8601 date or a phrase such as "in 1 hour". A date without an offset is UTC; for WIB add +07:00.'],
        ];
        $headers = [
            ['Idempotency-Key', 'string', 'Repeat-safe sends: the same key returns the same email instead of sending twice.'],
            ['X-Provider', 'string', 'Same as the provider field, for SDKs that do not let you add fields.'],
            ['X-Route', 'string', 'Like the route field, but an unknown route is ignored instead of refused.'],
        ];
        $send = ['from' => 'Acme <hello@acme.com>', 'to' => ['user@example.com'], 'template' => ['id' => 'order-shipped', 'variables' => ['name' => 'Raka', 'order' => 'LMN-20418']]];
        $summary = [
            'object' => 'email', 'id' => self::EMAIL, 'to' => ['user@example.com'], 'from' => 'Acme <hello@acme.com>',
            'created_at' => self::TIME, 'subject' => 'Hello', 'bcc' => null, 'cc' => null, 'reply_to' => null,
            'last_event' => 'delivered', 'scheduled_at' => null, 'status' => 'sent', 'provider' => 'Primary SMTP', 'route' => 'transactional',
            'provider_message_id' => '<abc@acme.com>', 'attempts' => 1, 'sent_at' => '2026-12-27T09:00:02+00:00', 'failed_reason' => null,
        ];
        $id = ['{id}' => self::EMAIL];
        $receipt = ['object' => 'email', 'id' => self::EMAIL];

        return [
            ['method' => 'POST', 'path' => '/emails', 'key' => 'send', 'summary' => 'Send one email', 'headers' => $headers, 'body' => $body,
                'example' => $send,
                'variants' => [
                    'Template through one provider' => $send + ['provider' => 'Resend'],
                    'Template through a route' => $send + ['route' => 'transactional'],
                ],
                'response' => ['id' => self::EMAIL]],
            ['method' => 'POST', 'path' => '/emails/batch', 'key' => 'send', 'summary' => 'Send up to 100 emails', 'headers' => $headers, 'body' => $body, 'list' => true,
                'note' => 'The body is an array of emails. One invalid email rejects the whole batch.',
                'example' => [
                    ['from' => 'hello@acme.com', 'to' => ['one@example.com'], 'subject' => 'Hello', 'text' => 'First'],
                    ['from' => 'hello@acme.com', 'to' => ['two@example.com'], 'subject' => 'Hello', 'text' => 'Second'],
                ],
                'response' => ['data' => [['id' => self::EMAIL], ['id' => '01a2b560-3262-73eb-8fe2-09c757a1b0d2']]]],
            ['method' => 'GET', 'path' => '/emails', 'key' => 'read', 'summary' => 'List emails, newest first',
                'note' => 'Only the emails sent with this key, or every email for a key that reads all emails.',
                'query' => [...self::PAGING, ['status', 'string', implode(', ', Email::STATUSES).'.']],
                'response' => ['object' => 'list', 'has_more' => false, 'data' => [$summary]]],
            ['method' => 'GET', 'path' => '/emails/{id}', 'key' => 'read', 'summary' => 'Get one email with its content', 'ids' => $id,
                'response' => $summary + ['html' => '<p>It works!</p>', 'text' => null, 'tags' => null]],
            ['method' => 'GET', 'path' => '/emails/{id}/attempts', 'key' => 'read', 'summary' => 'See which providers were tried', 'ids' => $id,
                'note' => 'Oldest first, so a failover reads from top to bottom.',
                'response' => ['object' => 'list', 'data' => [
                    ['object' => 'attempt', 'provider' => 'Mailgun EU', 'status' => 'failed', 'error_code' => '503', 'error_message' => 'Service temporarily unavailable', 'duration_ms' => 1893, 'created_at' => self::TIME],
                    ['object' => 'attempt', 'provider' => 'Resend', 'status' => 'sent', 'error_code' => null, 'error_message' => null, 'duration_ms' => 1146, 'created_at' => self::TIME],
                ]]],
            ['method' => 'PATCH', 'path' => '/emails/{id}', 'key' => 'read', 'summary' => 'Reschedule a scheduled email', 'ids' => $id,
                'body' => [['scheduled_at', 'string', 'The new date, in the future. UTC unless it has an offset.', true]],
                'example' => ['scheduled_at' => 'in 2 hours'], 'response' => $receipt],
            ['method' => 'POST', 'path' => '/emails/{id}/cancel', 'key' => 'read', 'summary' => 'Cancel a scheduled email', 'ids' => $id, 'response' => $receipt],
            ['method' => 'POST', 'path' => '/emails/{id}/retry', 'key' => 'read', 'summary' => 'Send a failed email again', 'ids' => $id,
                'note' => 'Keeps the same email id, and the provider or route it was sent with. Pass one of the fields to change that, or "provider": null to follow the routing rules.',
                'body' => [
                    ['provider', 'string', 'Name or id. Only this provider is used.'],
                    ['route', 'string', 'Name or id. Not together with provider.'],
                ],
                'example' => ['provider' => 'Resend'], 'variants' => ['Through a route' => ['route' => 'transactional']],
                'response' => $receipt],
        ];
    }

    private static function routing(): array
    {
        return [
            ['method' => 'GET', 'path' => '/providers', 'key' => 'read', 'summary' => 'List providers',
                'note' => 'available is false while a provider is paused or resting after errors. When from is set, mail through this provider leaves with that address and your own from becomes the reply address.',
                'response' => ['object' => 'list', 'data' => [
                    ['object' => 'provider', 'id' => '2', 'name' => 'Resend', 'type' => 'resend', 'from' => null, 'active' => true, 'available' => true],
                ]]],
            ['method' => 'GET', 'path' => '/routes', 'key' => 'read', 'summary' => 'List routes with their providers',
                'response' => ['object' => 'list', 'data' => [
                    ['object' => 'route', 'id' => '1', 'name' => 'transactional', 'strategy' => 'failover', 'default' => false, 'active' => true, 'providers' => ['Resend', 'Mailgun EU']],
                ]]],
        ];
    }

    private static function templates(): array
    {
        $fields = fn (bool $required) => [
            ['name', 'string', 'Unique name, up to 120 characters.', $required],
            ['subject', 'string', 'May contain variables.', $required],
            ['html', 'string', 'HTML body. Send html, text or both.'],
            ['text', 'string', 'Plain-text body.'],
        ];
        $summary = ['object' => 'template', 'id' => '7', 'name' => 'order-shipped', 'subject' => 'Order {{ order }} is on its way',
            'variables' => ['order', 'name'], 'created_at' => self::TIME, 'updated_at' => self::TIME];
        $id = ['{id}' => '7'];
        $receipt = ['object' => 'template', 'id' => '7'];

        return [
            ['method' => 'GET', 'path' => '/templates', 'key' => 'full', 'summary' => 'List templates', 'query' => self::PAGING,
                'response' => ['object' => 'list', 'has_more' => false, 'data' => [$summary]]],
            ['method' => 'POST', 'path' => '/templates', 'key' => 'full', 'summary' => 'Create a template', 'body' => $fields(true),
                'example' => ['name' => 'welcome', 'subject' => 'Welcome, {{ name }}', 'html' => '<p>Hi {{ name }}, your account is ready.</p>'],
                'response' => $receipt],
            ['method' => 'GET', 'path' => '/templates/{id}', 'key' => 'full', 'summary' => 'Get one template with its content', 'ids' => $id,
                'response' => $summary + ['html' => '<p>Hi {{ name }}, order {{ order }} has shipped.</p>', 'text' => null]],
            ['method' => 'PATCH', 'path' => '/templates/{id}', 'key' => 'full', 'summary' => 'Change a template', 'ids' => $id, 'body' => $fields(false),
                'note' => 'Fields you leave out stay as they are. Broadcasts that already exist keep their copy.',
                'example' => ['subject' => 'Your order {{ order }} has shipped'], 'response' => $receipt],
            ['method' => 'POST', 'path' => '/templates/{id}/duplicate', 'key' => 'full', 'summary' => 'Copy a template', 'ids' => $id, 'response' => ['object' => 'template', 'id' => '8']],
            ['method' => 'DELETE', 'path' => '/templates/{id}', 'key' => 'full', 'summary' => 'Delete a template', 'ids' => $id, 'response' => $receipt + ['deleted' => true]],
        ];
    }

    private static function contacts(): array
    {
        $fields = [
            ['name', 'string', 'Full name. You can send first_name and last_name instead.'],
            ['first_name', 'string', 'Joined with last_name into name.'],
            ['last_name', 'string', 'Joined with first_name into name.'],
            ['properties', 'object', 'Your own fields, e.g. {"city": "Solo"}. They are merged; null removes one. Templates use them as {{ city }}.'],
        ];
        $contact = ['object' => 'contact', 'id' => '42', 'email' => 'raka@example.com', 'name' => 'Raka Pratama', 'first_name' => 'Raka', 'last_name' => 'Pratama',
            'unsubscribed' => false, 'status' => 'subscribed', 'properties' => ['city' => 'Solo'], 'created_at' => self::TIME];
        $id = ['{id}' => 'raka@example.com'];
        $both = $id + ['{segment}' => '3'];
        $receipt = ['object' => 'contact', 'id' => '42'];
        $segment = ['object' => 'segment', 'id' => '3'];

        return [
            ['method' => 'GET', 'path' => '/contacts', 'key' => 'full', 'summary' => 'List contacts, newest first',
                'query' => [...self::PAGING, ['segment_id', 'string', 'Only contacts of this segment.'], ['status', 'string', implode(', ', Contact::STATUSES).'.']],
                'response' => ['object' => 'list', 'has_more' => false, 'data' => [$contact]]],
            ['method' => 'POST', 'path' => '/contacts', 'key' => 'full', 'summary' => 'Create or update a contact',
                'note' => 'An address you already have is updated. Somebody who unsubscribed stays unsubscribed.',
                'body' => [['email', 'string', 'Stored in lowercase.', true], ...$fields, ['unsubscribed', 'boolean', 'true unsubscribes the contact.'], ['segments', 'string[]', 'Ids of the segments to add the contact to.']],
                'example' => ['email' => 'raka@example.com', 'name' => 'Raka Pratama', 'properties' => ['city' => 'Solo'], 'segments' => ['3']],
                'response' => $receipt],
            ['method' => 'GET', 'path' => '/contacts/{id}', 'key' => 'full', 'summary' => 'Get one contact', 'ids' => $id, 'response' => $contact],
            ['method' => 'PATCH', 'path' => '/contacts/{id}', 'key' => 'full', 'summary' => 'Change a contact', 'ids' => $id,
                'note' => 'This is the only call that can subscribe somebody again. Do that only when they asked for it.',
                'body' => [['email', 'string', 'A new address.'], ...$fields, ['unsubscribed', 'boolean', 'true unsubscribes, false subscribes again.']],
                'example' => ['unsubscribed' => true], 'response' => $receipt],
            ['method' => 'DELETE', 'path' => '/contacts/{id}', 'key' => 'full', 'summary' => 'Delete a contact', 'ids' => $id, 'response' => $receipt + ['deleted' => true],
                'note' => 'This also forgets that they unsubscribed. To stop mailing somebody, set unsubscribed instead.'],
            ['method' => 'GET', 'path' => '/contacts/{id}/segments', 'key' => 'full', 'summary' => 'List the segments of a contact', 'ids' => $id,
                'response' => ['object' => 'list', 'data' => [$segment + ['name' => 'Newsletter']]]],
            ['method' => 'POST', 'path' => '/contacts/{id}/segments/{segment}', 'key' => 'full', 'summary' => 'Add a contact to a segment', 'ids' => $both, 'response' => $segment],
            ['method' => 'DELETE', 'path' => '/contacts/{id}/segments/{segment}', 'key' => 'full', 'summary' => 'Remove a contact from a segment', 'ids' => $both, 'response' => $segment + ['deleted' => true]],
        ];
    }

    private static function segments(): array
    {
        $segment = ['object' => 'segment', 'id' => '3', 'name' => 'Newsletter', 'description' => null, 'contacts' => 128, 'created_at' => self::TIME];
        $id = ['{id}' => '3'];

        return [
            ['method' => 'GET', 'path' => '/segments', 'key' => 'full', 'summary' => 'List segments', 'query' => self::PAGING,
                'response' => ['object' => 'list', 'has_more' => false, 'data' => [$segment]]],
            ['method' => 'POST', 'path' => '/segments', 'key' => 'full', 'summary' => 'Create a segment',
                'body' => [['name', 'string', 'Unique name, up to 80 characters.', true], ['description', 'string', 'A note for your team.']],
                'example' => ['name' => 'Beta testers'], 'response' => ['object' => 'segment', 'id' => '4', 'name' => 'Beta testers']],
            ['method' => 'GET', 'path' => '/segments/{id}', 'key' => 'full', 'summary' => 'Get one segment', 'ids' => $id, 'response' => $segment],
            ['method' => 'DELETE', 'path' => '/segments/{id}', 'key' => 'full', 'summary' => 'Delete a segment', 'ids' => $id,
                'note' => 'The contacts are kept. Broadcast drafts for this segment are canceled.', 'response' => ['object' => 'segment', 'id' => '3', 'deleted' => true]],
        ];
    }

    private static function broadcasts(): array
    {
        $summary = ['object' => 'broadcast', 'id' => self::BROADCAST, 'name' => 'January news', 'segment_id' => '3', 'status' => 'draft', 'from' => 'Acme <hello@acme.com>',
            'subject' => 'News for {{ name }}', 'reply_to' => null, 'route' => null, 'provider' => 'Resend', 'counts' => ['total' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0],
            'created_at' => self::TIME, 'scheduled_at' => null, 'started_at' => null, 'finished_at' => null];
        $id = ['{id}' => self::BROADCAST];
        $receipt = fn (string $status) => ['object' => 'broadcast', 'id' => self::BROADCAST, 'status' => $status];

        return [
            ['method' => 'GET', 'path' => '/broadcasts', 'key' => 'full', 'summary' => 'List broadcasts, newest first',
                'query' => [...self::PAGING, ['status', 'string', implode(', ', Broadcast::STATUSES).'.']],
                'response' => ['object' => 'list', 'has_more' => false, 'data' => [$summary]]],
            ['method' => 'POST', 'path' => '/broadcasts', 'key' => 'full', 'summary' => 'Create a broadcast',
                'note' => 'Creates a draft, unless you add "send": true. An unsubscribe link is added to every email.',
                'body' => [
                    ['segment_id', 'string', 'Who receives it. "all" means every subscribed contact.', true],
                    ['subject', 'string', 'Required, unless the template has one. May contain variables.'],
                    ['html', 'string', 'HTML body. Send html, text or both, or a template_id.'],
                    ['text', 'string', 'Plain-text body.'],
                    ['template_id', 'string', 'Copies subject, html and text from a template.'],
                    ['name', 'string', 'Shown in the dashboard. Defaults to the subject.'],
                    ['from', 'string', 'Falls back to the default from address.'],
                    ['reply_to', 'string | string[]', 'Where answers go.'],
                    ['provider', 'string', 'Name or id. Every email goes through this provider and no other.'],
                    ['route', 'string', 'Name or id of the route to start with. Not together with provider.'],
                    ['per_minute', 'integer', 'Speed limit, 1 to 10000 emails per minute.'],
                    ['send', 'boolean', 'true sends without a separate call.'],
                    ['scheduled_at', 'string', 'Together with "send": true, the date to start. UTC unless it has an offset.'],
                ],
                'example' => ['segment_id' => '3', 'name' => 'January news', 'from' => 'Acme <hello@acme.com>', 'subject' => 'News for {{ name }}', 'html' => '<p>Hi {{ name }}, here is what changed.</p>', 'provider' => 'Resend'],
                'response' => $receipt('draft')],
            ['method' => 'GET', 'path' => '/broadcasts/{id}', 'key' => 'full', 'summary' => 'Get one broadcast with its progress', 'ids' => $id,
                'response' => $summary + ['html' => '<p>Hi {{ name }}, here is what changed.</p>', 'text' => null]],
            ['method' => 'POST', 'path' => '/broadcasts/{id}/send', 'key' => 'full', 'summary' => 'Send a draft now or later', 'ids' => $id,
                'note' => 'The recipients are fixed at this moment, also for a scheduled broadcast.',
                'body' => [['scheduled_at', 'string', 'ISO 8601 date or a phrase such as "in 1 hour". A date without an offset is UTC. Leave it out to send now.']],
                'example' => ['scheduled_at' => 'in 1 hour'], 'response' => $receipt('scheduled')],
            ['method' => 'POST', 'path' => '/broadcasts/{id}/pause', 'key' => 'full', 'summary' => 'Pause a running broadcast', 'ids' => $id,
                'note' => 'Emails already in the queue still go out.', 'response' => $receipt('paused')],
            ['method' => 'POST', 'path' => '/broadcasts/{id}/resume', 'key' => 'full', 'summary' => 'Resume a paused broadcast', 'ids' => $id, 'response' => $receipt('running')],
            ['method' => 'POST', 'path' => '/broadcasts/{id}/cancel', 'key' => 'full', 'summary' => 'Stop a broadcast for good', 'ids' => $id, 'response' => $receipt('canceled')],
            ['method' => 'DELETE', 'path' => '/broadcasts/{id}', 'key' => 'full', 'summary' => 'Delete a draft', 'ids' => $id,
                'response' => ['object' => 'broadcast', 'id' => self::BROADCAST, 'deleted' => true]],
        ];
    }
}
