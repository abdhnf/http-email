<?php

return [
    // The time zone of every time in the dashboard, the Mini App and quoted mail. Storage stays UTC.
    'display_timezone' => env('MAILROUTE_TIMEZONE') ?: 'Asia/Jakarta',

    // Requests per minute per API key on the public email API.
    'api_rate_limit' => (int) env('MAILROUTE_API_RATE_LIMIT', 600),

    // Start the queue worker from the scheduler (cron) instead of a supervisor.
    'queue_via_scheduler' => (bool) env('MAILROUTE_QUEUE_VIA_SCHEDULER', false),

    // Failed dashboard sign-ins allowed per email+IP before a lockout (an IP gets 4x this across all emails).
    'login_max_attempts' => (int) env('MAILROUTE_LOGIN_MAX_ATTEMPTS', 5),
    'login_lockout_minutes' => (int) env('MAILROUTE_LOGIN_LOCKOUT_MINUTES', 30),

    // Emergency switch: ignore the reCAPTCHA setting (e.g. wrong keys locked everyone out).
    'captcha_disabled' => (bool) env('MAILROUTE_CAPTCHA_DISABLED', false),

    // Queue workers started by the scheduler (shared hosting). "Auto" runs one per CPU core up to this cap;
    // the number can also be fixed in Settings. MAILROUTE_QUEUE_CORES overrides the core detection.
    'queue_max_workers' => (int) env('MAILROUTE_QUEUE_MAX_WORKERS', 8),
    'queue_cores' => (int) env('MAILROUTE_QUEUE_CORES', 0),

    // Required (as ?setup=...) to create the first admin from the login page in production.
    'setup_token' => env('MAILROUTE_SETUP_TOKEN'),

    // Shared with the Cloudflare Worker in workers/inbound that sends no ID. Empty = only Workers from the dashboard.
    'inbound_secret' => env('MAILROUTE_INBOUND_SECRET'),
    // Still accepted while the Worker is being switched to a new secret.
    'inbound_secret_previous' => env('MAILROUTE_INBOUND_SECRET_PREVIOUS'),
    // Cloudflare Email Routing accepts 25 MiB; one extra MiB of headroom.
    'inbound_max_bytes' => 26 * 1024 * 1024,

    // Where browsers reach Reverb, e.g. http://localhost:8080 in development. Empty = the address of the
    // dashboard itself, with /app/ passed on to Reverb by the web server.
    'websocket_url' => env('MAILROUTE_WEBSOCKET_URL'),

    // Telegram signs who opened the Mini App with this key. Only the test environment of Telegram has another one.
    'telegram_public_key' => env('MAILROUTE_TELEGRAM_PUBLIC_KEY', 'e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d'),

    // attachments[].path may only fetch public hosts on ports 80/443; set true to allow private/internal URLs.
    'allow_private_attachment_urls' => (bool) env('MAILROUTE_ALLOW_PRIVATE_ATTACHMENT_URLS', false),
];
