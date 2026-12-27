# mailroute-inbound

Cloudflare Worker that receives mail from Email Routing and hands it to mailroute. Each email is written to R2
before it is accepted, so nothing is lost while mailroute is down: a cron retries every 5 minutes. The Worker does
not parse mail and has no list of domains; the mailboxes in mailroute decide what is accepted.

| R2 prefix | Holds |
| --- | --- |
| `pending/` | Waiting for delivery. Normally empty. Never add a lifecycle rule here. |
| `failed/` | Refused by mailroute (404, 413, 422) or undelivered for 7 days. Give it a 30-day lifecycle rule. |
| `config/` | Cached mailbox list and the `requeue` marker. |

## Set up

1. In mailroute's `.env`, set `MAILROUTE_INBOUND_SECRET` (`openssl rand -hex 32`), then run `php artisan config:cache`
   if you cache the config. Create the mailboxes in the dashboard first, otherwise their mail is refused.
2. Deploy:

   ```bash
   npm install
   cp wrangler.toml.example wrangler.toml     # set MAILROUTE_URL
   npx wrangler r2 bucket create mailroute-inbound
   npx wrangler r2 bucket lifecycle add mailroute-inbound failed-30d failed/ --expire-days 30
   npx wrangler deploy
   npx wrangler secret put INBOUND_SECRET     # same value as MAILROUTE_INBOUND_SECRET
   ```

3. In Cloudflare, under Email Routing, point an address or the catch-all at `mailroute-inbound`.

If a firewall rule or Bot Fight Mode answers the Worker with 403, add an exception for `/inbound/*`. The mail waits
in `pending/` meanwhile.

## Update

Update mailroute first, then the Worker (`npx wrangler deploy`). An older mailroute ignores what a newer Worker reports,
and a newer mailroute accepts an older Worker without a report, so mail keeps arriving in between.

## Look after it

- **Inbox health** in mailroute shows the last contact and how much is in `pending/` and `failed/`. The cron counts both
  before each request for the mailbox list, every 5 minutes. Mail younger than 2 minutes is not counted.
- For Telegram alerts, set *Chat ID for system alerts* in mailroute's settings: silent Worker or held mail for over
  15 minutes, and growth of `failed/`. They come from mailroute's scheduler. When that server is down there is no alert,
  so watch `https://<your mailroute>/up` with an uptime monitor elsewhere.

- `npx wrangler tail` shows errors. Mail in `pending/` that does not move usually means a wrong secret (401) or a
  firewall (403).
- After fixing the cause, send everything in `failed/` around again. The cron removes the marker when it is done:

  ```bash
  echo 1 | npx wrangler r2 object put mailroute-inbound/config/requeue --pipe --remote
  ```

- To change the secret: put the old value in `MAILROUTE_INBOUND_SECRET_PREVIOUS` and the new one in
  `MAILROUTE_INBOUND_SECRET`, run `wrangler secret put INBOUND_SECRET`, then clear the previous one.

## Develop

```bash
npm test && npm run typecheck
cp .dev.vars.example .dev.vars    # MAILROUTE_URL and INBOUND_SECRET of your local mailroute
npx wrangler dev
curl -X POST 'http://localhost:8787/cdn-cgi/handler/email?from=a@example.com&to=info@example.com' \
  --data-binary @../../tests/Fixtures/inbound/sederhana.eml
curl 'http://localhost:8787/cdn-cgi/handler/scheduled'    # run the cron; it skips mail younger than 2 minutes
```

`php artisan serve` keeps PHP's default `post_max_size` of 8 MB; raise it to test large mail.
