<?php

namespace App\Livewire;

use App\Http\ApiReference;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Docs')]
class Docs extends Component
{
    public function render()
    {
        $base = rtrim(config('app.url'), '/');

        $snippets = [
            'curl' => <<<SH
curl -X POST {$base}/emails \\
  -H "Authorization: Bearer re_your_key" \\
  -H "Content-Type: application/json" \\
  -d '{
    "from": "Acme <hello@acme.com>",
    "to": ["user@example.com"],
    "subject": "Hello",
    "html": "<p>It works!</p>",
    "tags": [{ "name": "category", "value": "welcome" }]
  }'
SH,
            'node' => <<<JS
// npm install resend
// The Resend SDK reads RESEND_BASE_URL, so no code changes are needed:
//   RESEND_BASE_URL={$base}
import { Resend } from 'resend';

const resend = new Resend(process.env.RESEND_API_KEY);

const { data, error } = await resend.emails.send({
  from: 'Acme <hello@acme.com>',
  to: ['user@example.com'],
  subject: 'Hello',
  html: '<p>It works!</p>',
});
JS,
            'python' => <<<PY
# pip install resend
import resend

resend.api_key = "re_your_key"
resend.api_url = "{$base}"

resend.Emails.send({
    "from": "Acme <hello@acme.com>",
    "to": ["user@example.com"],
    "subject": "Hello",
    "html": "<p>It works!</p>",
})
PY,
            'php' => <<<PHP
// Laravel HTTP client (any PSR-18 client works the same way)
\$response = Http::withToken(env('MAILROUTE_KEY'))
    ->post('{$base}/emails', [
        'from' => 'Acme <hello@acme.com>',
        'to' => ['user@example.com'],
        'subject' => 'Hello',
        'html' => '<p>It works!</p>',
    ]);

\$id = \$response->json('id');
PHP,
        ];

        $headers = [
            ['Authorization', 'Bearer re_… (required)'],
            ['Idempotency-Key', 'Repeat-safe sends: the same key returns the same email instead of sending twice.'],
            ['X-Provider', 'Send through this provider only, by name or id.'],
            ['X-Route', 'Force a route by name or id, skipping condition matching.'],
        ];

        return view('livewire.docs', ['base' => $base, 'snippets' => $snippets, 'headers' => $headers, 'groups' => ApiReference::groups()]);
    }
}
