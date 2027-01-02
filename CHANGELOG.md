# Changelog

What to know before updating. Newest first.

## 2027-01-02: members are told who joins their mailbox

Run `php artisan migrate`, `npm run build` and `php artisan view:clear`.

**Added**

- When somebody is added to a mailbox, its members see in their inbox who it was and who did it, also in the Mini App. Anybody who manages mailboxes can add themself, and until now nobody heard about it. The notice stays until each member dismisses it, even if the new member is removed again.
- Somebody removed from a mailbox is told as well.
- Members are also told when somebody sends the mailbox's Telegram notifications to another chat, or turns on the text of emails in them. No further migration.

## 2027-01-02: inbox mail in the send log

Run `php artisan view:clear` and `npm run build`. No migration.

**Changed**

- The send log, its search, its counts and the CSV export leave out mail sent from a mailbox you are not a member of, for owners too. Before, everybody with *View send log* saw its subject and recipients. Retrying or canceling it from the log needs the same membership.
- The counts on the overview still include it, so they can be higher than those of the log.

## 2027-01-02: times in WIB

Run `npm run build`, `php artisan view:clear` and `php artisan config:cache`, then `php artisan queue:restart`. No migration: stored times stay UTC.

**Changed**

- The dashboard, the Mini App, exports and quoted mail show times in Asia/Jakarta. Set `MAILROUTE_TIMEZONE` for another zone.
- A time typed into *Send email* or a broadcast is read in that zone. It was UTC before. Emails and broadcasts already scheduled keep their moment.
- "Today" and the days in the charts start at midnight in that zone. Daily provider limits still reset at 00:00 UTC (07:00 WIB).
- The API still answers in UTC, and reads a `scheduled_at` without an offset as UTC.

**Fixed**

- `scheduled_at` with an offset, such as `2027-01-05T09:00:00+07:00`, lost that offset: the email left 7 hours late.
- The database session is now always UTC. On a server set to another zone, two timestamps were written in local time.

## 2027-01-02: default sender for inbox mail through a chosen provider

Run `npm run build` and `php artisan view:clear`, then `php artisan queue:restart`. No migration.

**Fixed**

- Inbox mail sent through a provider you choose now leaves from the *Default sender* of that provider when it is on another domain, with the mailbox as Reply-To, like mail from Send email. Before, it kept the mailbox address, and a provider such as Brevo accepted the email and then dropped it. *Send via* shows the address that will be used.

## 2027-01-02: choose how an email is sent

Run `php artisan migrate` and `npm run build`, then `php artisan queue:restart`.

**Added**

- *Send via* in Send email, in new emails, replies and forwards from the inbox (also in the Mini App), and in broadcasts: follow the routing rules, start with one route, or use one provider and no other. In the inbox it needs *Compose & send*.
- *Send again* next to a message from the inbox that failed, with the same choice.
- API: `POST /emails/{id}/retry` takes `provider` or `route`, and `"provider": null` goes back to the routing rules. `POST /broadcasts` takes `provider`, and its `route` can also be an id. Emails show the `route` they used, broadcasts their `route` and `provider`.

**Changed**

- *Router settings* has tabs: Sending, Broadcasts, Inbox and Sign-in. A link such as `/dashboard/settings#inbox` opens one.

Mail from the inbox still skips providers whose *Default sender* is on another domain. A provider somebody chooses is used all the same.

## 2027-01-02: more in the Telegram Mini App

Run `npm run build`, then `php artisan queue:restart`. No migration.

**Added**

- Notifications of new mail have two links: *Open in Telegram* opens the conversation in the Mini App, *Open in mailroute* the dashboard. The first one needs the Mini App to be on and a Main Mini App at @BotFather.
- People with *Manage mailboxes* set who can open each mailbox, also without access to the inbox. They still see no mail of mailboxes they are not in.
- From 1024px wide, the list stays beside the conversation.

## 2027-01-02: new emails from the inbox

Run `php artisan migrate` and `npm run build`, then `php artisan queue:restart`.

**Added**

- *New email* in the inbox, in the dashboard and the Mini App. It leaves from a mailbox, and the answer joins the same conversation. It needs *Compose & send* and *Read and reply* in an active mailbox; answering still needs only the second.
- A *Sent* folder with every conversation somebody wrote in from the inbox, including earlier replies.

Emails nobody answered are kept as long as received mail, not as long as the send log.

## 2027-01-02: the inbox in a Telegram Mini App

Run `php artisan migrate` and `npm run build`. Nothing changes until an owner turns it on under *Settings → Telegram Mini App*; the README has the steps.

**Added**

- A Mini App at `/miniapp`: members of a mailbox list, search and read its mail inside Telegram, and download attachments. Members with *Read and reply* answer and forward it, with files. Conversations can be starred, archived, trashed and marked as unread.
- It can open in fullscreen, as set for the bot at @BotFather.
- *Your account → Telegram* connects and disconnects a Telegram account. Somebody who manages users disconnects it by changing that user's email address or password.
- People with two-step verification enter a code once per device, then every 30 days.

A sign-in from Telegram does not open the dashboard. Replacing the bot by another one ends all connections, and people connect again.

## 2027-01-01: the whole email in Telegram

Run `php artisan migrate` and `npm run build`, then `php artisan queue:restart`.

**Changed**

- Telegram notifications now hold the text of the email, for every mailbox with a chat. **Everyone in that chat can read it**, and Telegram keeps its copy. To go back to sender and subject only, open the mailbox in *Mailboxes* and turn off *Include the text of the email*.
- Dialogs, lists and pages have one thin scrollbar that follows the light or dark theme.

## 2026-12-28: more than one inbound Worker

Run `php artisan migrate`. The existing Worker keeps working without changes. Update mailroute first, then that Worker, and add Workers in other Cloudflare accounts last; the steps are in `workers/inbound/README.md`.

**Added**

- *Inbox → Workers* (permission *Manage settings*): Workers for domains in other Cloudflare accounts, each with its own ID, secret and list of domains. A Worker sees and delivers only to mailboxes in its domains.
- Inbox health, the Overview and the Telegram alerts follow every Worker by itself. Alerts name the Worker.
- Mailboxes shows which Worker receives a domain, and warns when none does.

## 2026-12-28: sign in with Google

Run `composer install` (one new package, Laravel Socialite) and `php artisan migrate`. Nothing changes until an owner turns Google on.

**Added**

- Signing in with Google, for users who already have an account. Set it up under *Settings → Sign-in methods*; the README has the steps.
- Owners can turn off signing in with a password, once their own Google account is connected. `php artisan app:password-login-on` turns it back on.
- *Your account* connects and disconnects Google.
- The Google photo as avatar. For users who already connected Google it appears the next time they sign in with it or confirm with it.
- *Your account* opens after you confirm who you are, with your password or your connected Google account, and stays open for 15 minutes. Its forms no longer ask for the password.

**Changed**

- With Google on, the email and password form on the sign-in page opens with *Use email and password*. *Keep me signed in* belongs to that form; signing in with Google always lasts 12 hours.

## 2026-12-27: account security

**Before you update**

- **Everybody has to sign in again.** Old "Keep me signed in" cookies worked for 400 days and stop working with this update.
- **An API key now reads and changes only the emails it sent.** This includes existing keys: `GET /emails` and `GET /emails/{id}`, cancelling, rescheduling and sending again. Emails of other keys, and emails written in the dashboard, answer 404. An app that has to read all emails needs a new key with *Read all emails*, which only a user who may read email content can create.
- Run `composer install` (two new packages) and `php artisan migrate`.

**Added**

- Two-step verification with an authenticator app and recovery codes, under *Your account*. Settings can require it for owners. `php artisan app:reset-2fa <email>` helps a user who lost their phone.
- *Your account* for every user: change your password, sign out other devices.
- Growing pauses for wrong passwords at one account from many addresses.
- `X-Content-Type-Options`, `Referrer-Policy` and `Content-Security-Policy: frame-ancestors 'none'` on every page.

**Changed**

- Sign-ins end after 12 hours, or after 14 days with *Keep me signed in*, which is no longer ticked by default.
- Changing a password signs that user out on every other device.
- Users can only manage users and roles that have no more permissions than they have themselves, and only give permissions they have.
