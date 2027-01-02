<div align="center">

<img src="docs/media/logo.svg" width="72" height="72" alt="">

# mailroute

**One Resend-compatible API in front of every mail server you own.**
Route each email to your SMTP servers, Resend, SendGrid or Mailgun, fail over when one goes down,
and keep every send in a dashboard your team can actually use.

[![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-13%2B-4169E1?logo=postgresql&logoColor=white)](https://www.postgresql.org)
[![Livewire 4](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)](https://livewire.laravel.com)
[![Tailwind CSS 4](https://img.shields.io/badge/Tailwind-4-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Resend compatible](https://img.shields.io/badge/API-Resend%20compatible-000000)](#api)

[Features](#features) · [Quick start](#quick-start) · [API](#api) · [Routing](#how-routing-works) · [Deploy](#deploy)

</div>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/overview-dark.png">
  <img src="docs/screenshots/overview-light.png" alt="mailroute overview: delivered count, success rate, queue, average delivery time and an animated 30-day volume chart">
</picture>

## Why

Your app sends password resets, receipts and sign-in codes through one SMTP server. At 2 a.m. it stops answering and every email fails with it. Moving to a single email API swaps one point of failure for another.

mailroute sits in between. Your app talks to **one HTTP endpoint** that speaks Resend's API, and mailroute decides per email which of **your** providers sends it: by sender, recipient domain, tag or API key, by priority or by weight, within each provider's rate limits. When a provider fails, the same email goes out through the next one, and the broken provider is skipped until it recovers.

```mermaid
flowchart LR
    A[Your apps<br/>Resend SDK / curl] -- POST /emails --> B(mailroute API)
    B --> Q[[Queue]]
    Q --> R{Routing rules}
    R -- priority / weight / limits --> S1[SMTP server]
    R --> S2[Resend]
    R --> S3[SendGrid]
    R --> S4[Mailgun]
    S1 -. fails .-> R
```

## Features

<table>
<tr>
<td width="50%" valign="top">

**Read any email, see every attempt**
Click a row in the send log to open it: sandboxed HTML preview, plain text, source, attachments, and each delivery attempt with the provider, timing and error. Download it as `.eml`, duplicate it or retry it.

</td>
<td width="50%"><img src="docs/screenshots/email-drawer-light.png" alt="Email drawer with HTML preview and delivery attempts"></td>
</tr>
<tr>
<td><img src="docs/screenshots/routing-light.png" alt="Routing rules with a route simulator"></td>
<td valign="top">

**Rules decide who sends**
Match on sender domain, recipient domain (wildcards), tag or API key. Each route fails over by priority or splits traffic by weight. The simulator shows which providers an email would try, in order, before you send anything.

</td>
</tr>
<tr>
<td valign="top">

**Providers that know when they are broken**
SMTP (STARTTLS, SSL or plain), Resend, SendGrid and Mailgun (US/EU). Per-minute, hour and day limits are reserved atomically in Postgres; after repeated failures a provider is skipped for a cooldown, then probed again. Test the connection or send a test email from the dashboard.

</td>
<td><img src="docs/screenshots/providers-light.png" alt="Providers with health, limits and usage"></td>
</tr>
<tr>
<td><img src="docs/screenshots/roles-light.png" alt="Roles and permissions"></td>
<td valign="top">

**Users and roles you define**
Add teammates and give each a role. Roles are yours to create: tick exactly which of 20 permissions they get, for example a support role that sees the send log and can retry, but cannot read email content. The built-in Owner role always keeps full access.

</td>
</tr>
</table>

<details>
<summary><b>More screens</b>: send log, compose, users, docs, sign-in, dark mode</summary>
<br>

| Send log | Compose |
| --- | --- |
| ![Send log](docs/screenshots/emails-light.png) | ![Compose](docs/screenshots/compose-light.png) |
| **Users** | **Built-in API docs** |
| ![Users](docs/screenshots/users-light.png) | ![Docs](docs/screenshots/docs-light.png) |
| **Sign-in** (optional reCAPTCHA v2 / v3) | **Dark mode** |
| ![Sign in](docs/screenshots/login-light.png) | ![Dark mode](docs/screenshots/email-drawer-dark.png) |
| **Providers, dark** | **Routing, dark** |
| ![Providers in dark mode](docs/screenshots/providers-dark.png) | ![Routing in dark mode](docs/screenshots/routing-dark.png) |

</details>

### Everything in the box

- **Resend-compatible API**: `POST /emails`, `POST /emails/batch`, `GET /emails`, `GET /emails/{id}`, `PATCH /emails/{id}`, `POST /emails/{id}/cancel`, same payloads and error format, also under `/v1`. Scheduling (`scheduled_at`, ISO date or "in 1 hour"), `Idempotency-Key`, attachments (base64 or URL, 40 MB), tags and custom headers. `X-Route` forces a route.
- **API for the audience too**: templates (`POST /emails` accepts `template: {id, variables}`), contacts, segments and broadcasts, plus `POST /emails/{id}/retry` and `GET /emails/{id}/attempts`. The reference with a request and response for every endpoint is at `/dashboard/docs`, which also offers an OpenAPI file. API keys have three levels: sending, email and full access.
- **Smart retries**: connection and auth problems fail over to the next provider at once; rejected recipients (550-553) stop immediately; when every provider fails the email is retried after 1, 5 and 30 minutes.
- **Overview** with animated charts: daily volume for 7/14/30 days, status donut, provider share, top recipient domains, success rate and average delivery time.
- **Send log** with status tabs, search, filters, bulk retry of failed mail and CSV export. Mail sent from a mailbox is listed for its members only.
- **Contacts, templates and broadcasts**: import an `.xlsx`/`.csv` (with a styled template to
  download), keep lists, write templates with `{{ name }}`/`{{ company }}` variables, then send a
  campaign with a queue window, pause/resume/cancel and a per-recipient delivery log. Every broadcast
  email is a normal email, so routing, quotas and failover still apply, and it carries a working
  `List-Unsubscribe` link.
- **Inbox**: receive mail for any number of domains through a small Cloudflare Worker, read it in conversations,
  reply, reply all or forward, and write new emails. Only the members of a mailbox can open it, owners included. Remote images are
  blocked until you ask for them, and replies use the same routing and failover as everything else.
- **Inbox health**: Worker status, received mail, storage, processing time, mail held back in R2, first reply time and
  conversations waiting over 24 hours. Numbers only, no subjects or senders. Optional Telegram alerts when receiving breaks.
- **Compose** and schedule emails from the browser through the same routing as the API.
- **Users and dynamic roles**, deactivation that signs people out immediately, and protection against removing the last owner.
- **Your account** opens only after confirming the password or the connected Google account again. Google confirms from the session already in the browser, without showing its sign-in page.
- **Two-step verification**: codes from an authenticator app plus ten one-time recovery codes, turned on by each user under *Your account*. Owners can be required to use it, under Settings.
- **Sign in with Google**, a password, or both: an owner turns each on or off under Settings. Google only opens accounts that already exist, and its photo becomes the avatar.
- **Sign-in protection**: 5 wrong passwords for an account lock out that IP address for 30 minutes (20 across all accounts). Guesses at one account from many addresses get pauses of up to a minute. Optional Google reCAPTCHA v2 or v3.
- **Sessions that end**: after 12 hours, or 14 days with *Keep me signed in*. Changing your password signs out every other device.
- **Light and dark mode**, sidebar layout that works on phones.
- **No Redis needed**: the queue, cache and rate limiter run on PostgreSQL (`FOR UPDATE SKIP LOCKED`), so it also runs on shared hosting.

## Quick start

Requirements: PHP 8.3+ with `pdo_pgsql`, Composer, Node 20+, PostgreSQL 13+.

```bash
git clone https://github.com/Adytm404/http-email.git mailroute && cd mailroute
composer install
npm install && npm run build
cp .env.example .env
php artisan key:generate
# set APP_URL and the DB_* values in .env (for local development also set APP_ENV=local, APP_DEBUG=true)
php artisan migrate
```

```bash
php artisan serve
```

```bash
php artisan queue:work --queue=emails,default
```

Create the first admin with `php artisan app:create-admin you@example.com`, or open the login page with `?setup=<MAILROUTE_SETUP_TOKEN>` (set a long random token in `.env`; with `APP_ENV=local` a direct visit from the same machine needs no token). Then add a provider, an API key, and send.

Want the dashboard full of data like the screenshots? Seed a separate schema:

```bash
DB_SEARCH_PATH=demo php artisan migrate && DB_SEARCH_PATH=demo php artisan db:seed --class=DemoSeeder
```

<a id="api"></a>

## API

```bash
curl -X POST https://mail.example.com/emails \
  -H "Authorization: Bearer re_your_key" \
  -H "Content-Type: application/json" \
  -d '{"from":"Acme <hello@acme.com>","to":"user@example.com","subject":"Hello","html":"<p>It works</p>"}'
# {"id":"01a1ad3c-7e9b-7f1a-b5c2-4e0d9a6f2c11"}
```

Already on Resend? Keep your code and point the SDK at mailroute:

```bash
RESEND_BASE_URL=https://mail.example.com
```

```js
import { Resend } from 'resend';
const resend = new Resend(process.env.RESEND_API_KEY); // a mailroute key: re_...
await resend.emails.send({ from: 'Acme <hello@acme.com>', to: ['user@example.com'], subject: 'Hello', html: '<p>It works</p>' });
```

Errors use Resend's shape (`{"statusCode":422,"name":"validation_error","message":"…"}`). `GET /emails/{id}` adds `status`, `provider`, `provider_message_id`, `attempts`, `sent_at` and `failed_reason` to Resend's fields. Keys have three levels: sending, email and full access. A key reads only the emails it sent, so several apps can share one mailroute; reading all emails is a separate choice when you create the key.

## How routing works

1. If the request names a `provider` (or has an `X-Provider` header), only that provider is used: no other one is tried, so the email waits, retries or fails with it. If it names a `route`, or has an `X-Route` header naming an active route, that route is used. `GET /providers` and `GET /routes` list the choices. `POST /emails/{id}/retry` and `POST /broadcasts` take the same two fields, and the dashboard has them as *Send via* wherever you write an email.
2. Otherwise the first active route, top to bottom, whose conditions all match wins; if none match, the default route is used; with no routes, every active provider is used by priority.
3. Paused providers and providers cooling down after repeated failures are dropped. Failover orders the rest by priority; weighted draws the first by weight and keeps the others as fallbacks.
4. Each candidate must reserve a slot in its minute, hour and day limits (one atomic Postgres upsert), otherwise it is skipped.
5. A provider fault moves the email to the next candidate in the same run; a rejected recipient fails the email; if all candidates fail, the job retries with backoff.
6. **Default sender per provider.** A provider can have its own *Default sender (From)*, e.g. an address on the domain verified with that provider. Mail sent through it uses that From, and the original sender becomes the Reply-To (unless the email set one). Providers without one send with the From of each email. Mail from the inbox is the exception: it keeps the mailbox address and skips providers whose default sender is on another domain, unless you choose such a provider yourself. Then it leaves from that default sender too, with the mailbox as Reply-To. A "domain is not verified" answer from Resend, SendGrid or Mailgun moves the email to the next provider without counting a failure against the first.

## Deploy

**VPS**: serve `public/` with Nginx + PHP-FPM, run `php artisan config:cache route:cache view:cache`, and keep workers running with systemd or Supervisor:

```ini
# /etc/systemd/system/mailroute-worker@.service  (enable mailroute-worker@1 … @4)
[Service]
User=www-data
WorkingDirectory=/var/www/mailroute
ExecStart=/usr/bin/php artisan queue:work --queue=emails,default --sleep=1 --max-time=3600
Restart=always

[Install]
WantedBy=multi-user.target
```

```cron
* * * * * cd /var/www/mailroute && php artisan schedule:run >> /dev/null 2>&1
```

The scheduler is required for running broadcasts: it calls `broadcasts:tick` every minute, which tops up
the queue for campaigns in flight and starts scheduled ones. After deploying new code, run
`php artisan queue:restart` — a worker keeps the old code (and the old route table) in memory until it is
restarted.

**Shared hosting (cPanel)**: clone into the subdomain folder, keep `APP_ENV=production` and `APP_DEBUG=false`, set `SESSION_SECURE_COOKIE=true` behind HTTPS, point the document root at `public/` (or rewrite to it with `.htaccess`), set `MAILROUTE_QUEUE_VIA_SCHEDULER=true`, and add the single `schedule:run` cron above. The scheduler then starts queue workers every minute, each polling the queue for 55 seconds. By default it runs one worker per CPU core (up to `MAILROUTE_QUEUE_MAX_WORKERS`, 8), so a large batch is sent in parallel; under *Settings → Queue workers* you can switch to a fixed number. If outgoing SMTP is redirected to the local mail server, turn off *SMTP Restrictions* in WHM to use external SMTP providers.

### Receiving mail (optional)

Cloudflare Email Routing hands each email to the Worker in [`workers/inbound`](workers/inbound/README.md), which keeps
it in R2 until mailroute has stored it. Email Routing only reaches a Worker in the domain's own Cloudflare account, so
domains in several accounts need a Worker in each: add those under *Inbox → Workers* (permission *Manage settings*), each
with its own secret and domains. For a single account, `MAILROUTE_INBOUND_SECRET` is enough. Then add mailboxes in the dashboard, and give roles
the *Open the inbox* permission. Replies leave with the mailbox address, so every mailbox domain needs a provider
where it is verified. Providers with a *Default sender* on another domain are skipped; when none is left, the reply fails
and says why. From there you can send it again through a provider you choose. When its default sender is
on another domain, the email leaves from that address and answers still reach the mailbox.

Back up `storage/app/private/inbound` and `inbound-attachments` together with the database.

**Inbox health** in the dashboard (permission *Manage mailboxes*) shows for every Worker whether it is connected
and what is waiting. For Telegram alerts, set the bot token and *Chat ID for system alerts* under Settings, Inbox. They are sent by
this server's scheduler, so nothing arrives when the server itself is down: point an outside uptime monitor at `/up` for
that. After an update from a version without Inbox health, `inbound:classify` marks older newsletters by itself within
10 minutes, as part of the scheduler.

**Telegram, one topic per mailbox.** New mail can be announced in one group with a topic for each mailbox:

1. Create a bot with @BotFather and save its token under Settings, Inbox.
2. Turn on Topics in the group, and make the bot an admin with the right to manage topics.
3. In Mailboxes, enter the group's chat ID and press *Create topic*, or type the ID of an existing topic. Empty means
   General. *Send test message* shows at once whether Telegram accepts it.

Turning on Topics makes a normal group a supergroup, and that changes its chat ID. Everyone in the group sees every topic,
so use separate groups for different readers. The message holds the text of the email, which Telegram keeps even after the email
is deleted here. Turn off *Include the text of the email* for a mailbox to announce only the sender and subject. When a topic is deleted, its notifications go to General.

### The inbox in Telegram (optional)

A Mini App shows the inbox inside Telegram. It uses the bot of the notifications, and the same roles and mailbox members as the
dashboard: whoever may reply or write new emails there may do so here. People with *Manage mailboxes* set the members of each
mailbox; addresses, Telegram and Workers stay in the dashboard.

1. `APP_URL` has to be the public `https` address of the dashboard.
2. Save the bot token under *Settings, Inbox*.
3. At [@BotFather](https://t.me/BotFather), turn on the bot's **Main Mini App** with the address `APP_URL/miniapp`. Any
   launch mode works, fullscreen too.
4. As an owner, turn on *Settings, Inbox, Telegram Mini App*. Notifications of new mail then also have a link that opens the
   conversation in Telegram. If the Main Mini App was turned on later, save this setting again, so mailroute knows.
5. Everybody connects their own Telegram under *Your account*, by QR code or link.

It works in Telegram for Android, iOS and desktop, not in Telegram Web. Whoever has the bot token can send people who open the
bot to a page of their own and sign in with what they bring along, so keep it secret, ask for two-step verification, and replace
the token if it leaks.

### Live notifications (optional)

New mail appears in an open inbox within 30 seconds on its own. With [Laravel Reverb](https://laravel.com/docs/reverb)
running it is announced at once on every dashboard page, to the members of that mailbox only, and as a desktop
notification for those who turn it on in the inbox. The message holds the sender and subject, not the content. If Reverb
stops, mail is still received and the 30 second refresh takes over.

```dotenv
BROADCAST_CONNECTION=reverb
# Any id, plus two long random strings, e.g. from `openssl rand -hex 24`
REVERB_APP_ID=mailroute
REVERB_APP_KEY=
REVERB_APP_SECRET=
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
```

Browsers connect to the dashboard address, so Nginx passes `/app/` on to Reverb. Put this in the same `server` block:

```nginx
location /app/ {
    proxy_pass http://127.0.0.1:8080;
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_read_timeout 120s;
}
```

```ini
# /etc/systemd/system/mailroute-reverb.service
[Service]
User=www-data
WorkingDirectory=/var/www/mailroute
ExecStart=/usr/bin/php artisan reverb:start
Restart=always

[Install]
WantedBy=multi-user.target
```

After changing `.env`, run `php artisan config:cache` and `php artisan queue:restart`: the queue worker sends the
announcement. After deploying new code, run `php artisan reverb:restart` as well.

### Attachments in the dashboard

*Send email* and inbox replies take up to 20 files, 25 MB together. PHP and Nginx have to allow that much per file:
`upload_max_filesize=25M` and `post_max_size=26M` in php.ini, `client_max_body_size 26m;` in Nginx. With a lower PHP
limit the form shows that limit instead.

### Signing in with Google

1. In [Google Cloud Console](https://console.cloud.google.com/auth/clients), create an OAuth client of the type *Web application*. Its authorized redirect URI is `APP_URL` plus `/login/google/callback`; Settings shows the exact address. Google requires HTTPS, except for `localhost`.
2. As an owner, open *Settings → Sign-in methods*, tick *Google*, and save the client ID and secret.
3. Connect your own Google account under *Your account*. After that you can also turn off *Email and password*.

A Gmail or Google Workspace address that matches a user under *Users* is connected at the first sign-in. Anybody else connects it under *Your account*. While the consent screen in Google is in *Testing*, only the test users listed there get in. Two-step verification still applies.

`php artisan app:password-login-on` turns password sign-in back on if Google stops working.

## Configuration

| Variable | Default | |
| --- | --- | --- |
| `MAILROUTE_TIMEZONE` | `Asia/Jakarta` | Time zone of the times people see and type in the dashboard and the Mini App. Storage, the API and daily provider limits stay in UTC |
| `MAILROUTE_API_RATE_LIMIT` | `600` | API requests per minute per key |
| `MAILROUTE_QUEUE_VIA_SCHEDULER` | `false` | Start the queue workers from cron (shared hosting) |
| `MAILROUTE_QUEUE_MAX_WORKERS` | `8` | Most workers "auto" starts (one per CPU core up to this); a fixed number can be set under Settings |
| `MAILROUTE_QUEUE_CORES` | | Override the detected CPU core count (for hosts that report it wrongly) |
| `DB_QUEUE_RETRY_AFTER` | `180` | Seconds before a reserved job is handed to another worker; keep it above the 120 s job timeout |
| `MAILROUTE_SETUP_TOKEN` | | Required as `?setup=` to create the first admin from the login page (any environment, except a direct local visit under `APP_ENV=local`) |
| `MAILROUTE_ALLOW_PRIVATE_ATTACHMENT_URLS` | `false` | Allow `attachments[].path` to fetch private/internal addresses and non-80/443 ports |
| `MAILROUTE_INBOUND_SECRET` | | Shared with the inbound Worker that has no ID. Can stay empty when all Workers are added under *Inbox → Workers* |
| `MAILROUTE_INBOUND_SECRET_PREVIOUS` | | Old secret, still accepted during a rotation |
| `BROADCAST_CONNECTION` | `log` | `reverb` turns on live notifications; also needs the `REVERB_*` values above |
| `MAILROUTE_WEBSOCKET_URL` | | Where browsers reach Reverb, when that is not the dashboard address, e.g. `http://localhost:8080` in development |
| `MAILROUTE_LOGIN_MAX_ATTEMPTS` | `5` | Wrong passwords before an account is locked |
| `MAILROUTE_LOGIN_LOCKOUT_MINUTES` | `30` | Lockout length |
| `MAILROUTE_CAPTCHA_DISABLED` | `false` | Ignore the reCAPTCHA setting (recovery switch) |

Everything else (default sender, retention, failover threshold and cooldown, sign-in methods, reCAPTCHA keys) lives on the Settings page. `php artisan app:captcha-off` turns off a misconfigured captcha, and `php artisan app:reset-2fa you@example.com` turns off two-step verification for a user who lost their phone and recovery codes.

Two-step secrets are encrypted with `APP_KEY`. After changing that key, users can only sign in with a recovery code until the command resets them; keep the old key in `APP_PREVIOUS_KEYS` to avoid this.

## Development

Tests run against PostgreSQL in a separate `testing` schema (create it once with `CREATE SCHEMA testing;`), with fake drivers instead of real providers:

```bash
php artisan test
```

Stack: Laravel 13, Livewire 4, Tailwind CSS 4, components and motion ported from [Shadcn Vega](https://github.com/julianromli/shadcn-vega-faiz), [Tiptap](https://tiptap.dev/) for writing emails, Symfony Mailer, PostgreSQL. The screenshots use the fictional "Lumen" data from `DemoSeeder`.
