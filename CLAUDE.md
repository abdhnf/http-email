# mailroute

Self-hosted email router: Resend-compatible HTTP API in front of many SMTP/HTTP providers. See README.md for features.

## Layout
- `app/Http/Controllers/Api/EmailController.php` + `app/Services/EmailIntake.php`: public API (validation, idempotency, attachments, queueing). Errors use Resend's shape via `app/Http/ApiError.php` and the renderer in `bootstrap/app.php`. Templates, contacts, segments (contact lists) and broadcasts extend `ResourceController` and need a key with `full_access`.
- `app/Http/ApiReference.php`: every public endpoint described once; `/dashboard/docs` and the OpenAPI file are built from it, and `ApiReferenceTest` sends each example. Add new endpoints there.
- `app/Jobs/SendEmailJob.php`: walks the candidate providers, records `email_attempts`, retries with backoff.
- `app/Routing/`: `EmailRouter` (rule matching, failover/weighted ordering), `QuotaManager` (atomic Postgres upsert per minute/hour/day), `CircuitBreaker`.
- `app/Mail/Drivers/`: one driver per provider type; `DriverException` classifies failures as retryable / provider fault / permanent.
- `app/Inbound/` + `app/Http/Controllers/InboundController.php` + `workers/inbound/`: receiving mail. The Worker stores to R2 and posts the raw `.eml`; `ParseInboundEmailJob` parses and threads it. Every inbox query goes through `accessibleBy($user)` (mailbox membership, owners too); `emails` rows with a `mailbox_id` are private to that mailbox. Address rules are shared by PHP and the Worker via `tests/Fixtures/inbound/addresses.json`.
- `app/Events/InboxMailReceived.php` + `resources/js/realtime.js`: new mail over Reverb, one private channel per user (`routes/channels.php`). Optional: it must never make receiving fail, and `wire:poll` stays as the fallback. Browser events `inbox-mail` and `inbox-read` refresh the list and the unread count.
- Monitoring of receiving: `WorkerStatus` (the Worker's cron request is the heartbeat, plus its report of R2), `InboxStats`, `ReplyStats` and `InboundAlerts` in `app/Inbound/`, shown on `/dashboard/inbox/health`. Counts over all mailboxes, so they must never return a subject, sender or content.
- `app/Auth/`: `Permission`, `DashboardGuard` (the end of every sign-in; `EnsureSessionIsValid` asks it on each request), `TwoFactor`, `Backoff` (growing pauses for guesses) and `KnownDevice`. Nobody may grant or manage more rights than they have: use `User::canGrantRole` and `canManageUser`. API keys see emails through `ApiKey::visibleEmails()`. Tests with several browsers use `Tests\Support\UsesDevices`.
- Signing in: `SignInMethods` (Google and password, each can be off; the password is always on while Google is unusable), `GoogleLoginController` (never creates accounts; trusts an address only if Google manages it) and `SignIn`, which every method ends in so two-step verification is never skipped.
- `app/Livewire/` + `resources/views/livewire/`: dashboard. UI is a Blade/CSS port of Shadcn Vega (github.com/julianromli/shadcn-vega-faiz): tokens in `resources/css/app.css`, `ui-*` classes with their motion in `resources/css/components.css`, Tailwind for layout. No React and no other UI library: behaviour is Livewire + Alpine (`resources/js/app.js`). Shared UI in `resources/views/components/ui/`. Use `x-ui.select`, `x-ui.date-time`, `x-ui.number` and `x-ui.suggest` (`resources/js/pickers.js`) instead of the browser's own pickers; `wire:confirm` and `data-tip` open our dialog and tooltip (`resources/js/overlays.js`). A link to a file is `<x-ui.button download>`. Email bodies are written in `<x-ui.editor>` (Tiptap, `resources/js/editor.js`, loaded only where used); it opens HTML it cannot keep, such as tables, as source. Files are attached with `<x-ui.attachments>` and the `WithAttachments` trait. Reply HTML is cleaned by `app/Inbound/MessageHtml.php`.

## Conventions
- PostgreSQL only (jsonb, `ON CONFLICT`, `ilike`). No Redis: queue, cache and rate limiter use the database.
- API routes have no `/api` prefix (they mirror api.resend.com); the dashboard lives under `/dashboard`.
- Tests use the `testing` schema (`DB_SEARCH_PATH` in phpunit.xml) and `Tests\Support\FakeDriverFactory` instead of real providers.
- Commit and push to GitHub after each completed change.
