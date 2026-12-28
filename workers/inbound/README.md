# mailroute-inbound

Cloudflare Worker that receives mail from Email Routing and hands it to mailroute. Each email is written to R2
before it is accepted, so nothing is lost while mailroute is down: a cron retries every 5 minutes. The Worker does
not parse mail and has no list of domains; the mailboxes in mailroute decide what is accepted.

Email Routing can only use a Worker in the same Cloudflare account as the domain. For domains in one account, follow
[Set up](#set-up). For more accounts, add [a Worker in each](#a-worker-in-another-cloudflare-account).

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

## A Worker in another Cloudflare account

It runs the same code and calls the same mailroute, but has an ID and a secret of its own. It sees and delivers only to
mailboxes in its domains. These steps use `campus` as the name of the account.

1. In mailroute, open *Inbox → Workers* (permission *Manage settings*) and add a Worker with the domains of that
   account. Keep the page with the ID and the secret open: the secret is shown once. Create the mailboxes too.
2. Sign in to that account. A profile keeps the sign-in apart from the one you already have (Wrangler 4 calls this
   feature experimental; without it, use an API token in `CLOUDFLARE_API_TOKEN`):

   ```bash
   npx wrangler auth create campus
   npx wrangler whoami --profile campus       # shows the account ID
   cp wrangler.toml.example wrangler.campus.toml
   ```

3. In `wrangler.campus.toml`, set `account_id`, `MAILROUTE_URL` and `WORKER_ID`. With `account_id` in the file, a command
   with the wrong profile fails instead of changing the wrong account.
4. Create the bucket and deploy. R2 has to be enabled once in the dashboard of a new account.

   ```bash
   npx wrangler r2 bucket create mailroute-inbound --profile campus -c wrangler.campus.toml
   npx wrangler r2 bucket lifecycle add mailroute-inbound failed-30d failed/ --expire-days 30 --profile campus -c wrangler.campus.toml
   npx wrangler deploy --profile campus -c wrangler.campus.toml
   npx wrangler secret put INBOUND_SECRET --profile campus -c wrangler.campus.toml
   ```

5. Wait until *Inbox → Workers* shows it as connected, at most 5 minutes. Only then point an address or the catch-all at
   `mailroute-inbound` under Email Routing in that account. Start with one test address.

Every other command on this page needs the same `--profile campus -c wrangler.campus.toml` for this Worker.

### Give the first Worker its own ID

Optional. Without an ID it keeps working with `MAILROUTE_INBOUND_SECRET` and may deliver to every mailbox. With one, it is
limited to its domains and its secret can be changed in the dashboard.

1. Add it under *Inbox → Workers* with all its domains.
2. Set `WORKER_ID` in `wrangler.toml`, run `npx wrangler deploy`, then `npx wrangler secret put INBOUND_SECRET`. Between the
   two, mailroute answers 401 and the mail waits in `pending/`.
3. When it shows as connected, empty `MAILROUTE_INBOUND_SECRET` on the server (and run `php artisan config:cache`). Within
   15 minutes, or mailroute reports the built-in Worker as disconnected.

## Update

Update mailroute first, then the Workers (`npx wrangler deploy`), the existing one before those in other accounts. An older
mailroute ignores what a newer Worker reports, and a newer mailroute accepts an older Worker without a report or an ID, so
mail keeps arriving in between.

## Look after it

- **Inbox health** in mailroute shows for every Worker the last contact and how much is in `pending/` and `failed/`. The cron counts both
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
  `MAILROUTE_INBOUND_SECRET`, run `wrangler secret put INBOUND_SECRET`, then clear the previous one. For a Worker with an
  ID, use *New secret* under *Inbox → Workers*, and *Remove old secret* once the new one is in use.
- A Worker disabled in mailroute gets 401 and its mail waits in `pending/`, for 7 days at most. To stop it for good, change
  Email Routing first.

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
