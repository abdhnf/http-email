<?php

use App\Auth\TwoFactor;
use App\Inbound\InboundAlerts;
use App\Inbound\MimeParser;
use App\Jobs\DispatchBroadcastJob;
use App\Jobs\ParseInboundEmailJob;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\MailThread;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Routing\QuotaManager;
use App\Support\QueueWorkers;
use Illuminate\Console\Scheduling\Schedule as Scheduler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

Artisan::command('emails:prune', function (QuotaManager $quota) {
    $days = max(1, (int) Setting::get('retention_days'));
    $cutoff = now()->subDays($days);
    $deleted = 0;

    Email::where('created_at', '<', $cutoff)
        ->whereNotIn('status', ['queued', 'sending', 'scheduled'])
        // Replies stay as long as their conversation does (see inbound:prune).
        ->whereNull('thread_id')
        ->select('id')
        ->chunkById(500, function ($emails) use (&$deleted) {
            foreach ($emails as $email) {
                Storage::disk('local')->deleteDirectory("attachments/{$email->id}");
            }
            $deleted += Email::whereIn('id', $emails->pluck('id'))->delete();
        });

    // Finished campaigns go with the email history; running ones never do.
    $broadcasts = Broadcast::whereIn('status', ['completed', 'canceled'])
        ->where('finished_at', '<', $cutoff)
        ->delete();

    // Import reports older than the window, plus uploads nobody finished.
    $imports = 0;
    foreach (ContactImport::where('created_at', '<', $cutoff)->get() as $import) {
        Storage::disk('local')->delete($import->filename);
        $import->delete();
        $imports++;
    }

    $orphans = 0;
    foreach (Storage::disk('local')->files('imports') as $file) {
        if (Storage::disk('local')->lastModified($file) >= now()->subDay()->timestamp) {
            continue;
        }
        if (ContactImport::where('filename', $file)->exists()) {
            continue;
        }
        Storage::disk('local')->delete($file);
        $orphans++;
    }

    // Optional: forget people who unsubscribed long ago. Subscribed contacts are never touched.
    $contactDays = Setting::get('contact_retention_days');
    $contacts = $contactDays === null || (int) $contactDays < 1
        ? 0
        : Contact::where('status', 'unsubscribed')
            ->where('unsubscribed_at', '<', now()->subDays((int) $contactDays))
            ->delete();

    $quota->prune();

    $this->info("Deleted {$deleted} emails, {$broadcasts} broadcast(s), {$imports} import report(s), "
        ."{$orphans} orphan import file(s) and {$contacts} unsubscribed contact(s).");
})->purpose('Delete emails, campaigns, import reports and old unsubscribed contacts past their retention');

Artisan::command('inbound:prune', function () {
    $days = Setting::get('inbound_retention_days');
    $deleted = 0;

    InboundEmail::where(fn ($q) => $q
        ->where('trashed_at', '<', now()->subDays(InboundEmail::TRASH_DAYS))
        ->when((int) $days >= 1, fn ($q) => $q->orWhere('received_at', '<', now()->subDays((int) $days))))
        ->select(['id', 'raw_path'])
        ->chunkById(200, function ($emails) use (&$deleted) {
            foreach ($emails as $email) {
                $email->purge();
                $deleted++;
            }
        });

    // Replies of a removed conversation lose their thread_id and then follow the normal email retention.
    // New emails nobody answered are kept as long as received mail is.
    $threads = MailThread::whereDoesntHave('inboundEmails')
        ->where(fn ($q) => $q->where('sent_only', false)
            ->when((int) $days >= 1, fn ($q) => $q->orWhere('last_message_at', '<', now()->subDays((int) $days))))
        ->delete();

    // Uploads that were interrupted.
    foreach (Storage::disk('local')->files('inbound/tmp') as $file) {
        if (Storage::disk('local')->lastModified($file) < now()->subDay()->timestamp) {
            Storage::disk('local')->delete($file);
        }
    }

    $this->info("Deleted {$deleted} received email(s) and {$threads} empty conversation(s).");
})->purpose('Delete received mail that is past its retention or has been in the trash for 30 days');

Artisan::command('inbound:recover', function () {
    // Stored but never parsed: the queue was down or the worker was killed.
    $ids = InboundEmail::stuck()->limit(200)->pluck('id');
    $ids->each(fn ($id) => ParseInboundEmailJob::dispatch($id));

    $this->info("Queued {$ids->count()} received email(s) for parsing again.");
})->purpose('Parse received mail that is stuck');

Artisan::command('inbound:classify', function (MimeParser $parser) {
    $done = 0;
    InboundEmail::whereNull('is_automated')->where('status', '!=', 'received')->select(['id', 'raw_path'])
        ->chunkById(200, function ($emails) use ($parser, &$done) {
            foreach ($emails as $email) {
                $email->forceFill(['is_automated' => rescue(fn () => $parser->isAutomated($email->raw_path), false)])->saveQuietly();
                $done++;
            }
        });

    $this->info("Looked at {$done} received email(s).");
})->purpose('Mark newsletters and automatic mail received before this was recorded');

Artisan::command('inbound:watch', function (InboundAlerts $alerts) {
    $this->info("Sent {$alerts->check()} message(s).");
})->purpose('Tell the alert chat when the Worker is silent or mail is held back');

Artisan::command('app:create-admin {email?} {--name=Admin}', function () {
    $email = $this->argument('email') ?? text('Email', required: true);
    $pass = password('Password (min 10 characters)', required: true, validate: fn ($v) => strlen($v) < 10 ? 'At least 10 characters.' : null);

    User::updateOrCreate(['email' => $email], [
        'name' => $this->option('name'),
        'password' => $pass,
        'role_id' => Role::owner()?->id,
        'is_active' => true,
    ]);
    $this->info("Admin {$email} saved.");
})->purpose('Create or reset a dashboard admin account');

Artisan::command('app:reset-2fa {email}', function (TwoFactor $twoFactor) {
    $user = User::where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->error('There is no user with this email address.');

        return 1;
    }

    $twoFactor->remove($user);
    // Whoever has the lost device may still be signed in on it.
    $user->forceFill(['remember_token' => null])->save();
    if (config('session.driver') === 'database') {
        DB::table(config('session.table'))->where('user_id', $user->id)->delete();
    }

    $this->info("Two-step verification is off for {$user->email}, and the user is signed out everywhere. They can sign in with their password and set it up again.");
})->purpose('Turn off two-step verification for a user who lost their device');

Artisan::command('app:password-login-on', function () {
    Setting::put('password_login', true);
    $this->info('Signing in with email and password is on.');
})->purpose('Turn password sign-in back on (e.g. when signing in with Google stopped working)');

Artisan::command('app:captcha-off', function () {
    Setting::put('captcha_mode', 'off');
    $this->info('Sign-in captcha turned off. Keys are kept; turn it back on under Settings.');
})->purpose('Turn off the sign-in reCAPTCHA (e.g. after configuring wrong keys)');

Artisan::command('broadcasts:tick', function () {
    // Running campaigns top up their queue window; scheduled ones start when their time comes.
    Broadcast::where('status', 'running')->pluck('id')
        ->each(fn ($id) => DispatchBroadcastJob::dispatch($id));

    $due = Broadcast::where('status', 'scheduled')->where('scheduled_at', '<=', now())->get();
    foreach ($due as $broadcast) {
        $broadcast->forceFill(['status' => 'running', 'started_at' => now()])->save();
        DispatchBroadcastJob::dispatch($broadcast->id);
    }

    $this->info("Tick: {$due->count()} scheduled campaign(s) started.");
})->purpose('Top up the queue for running broadcasts and start scheduled ones');

Schedule::command('inbound:prune')->dailyAt('02:50');
Schedule::command('inbound:recover')->everyThirtyMinutes()->withoutOverlapping();
// Has work to do once after the update, and for mail that could not be parsed.
Schedule::command('inbound:classify')->everyTenMinutes()->withoutOverlapping();
Schedule::command('inbound:watch')->everyMinute()->withoutOverlapping();
Schedule::command('emails:prune')->dailyAt('03:00');
Schedule::command('broadcasts:tick')->everyMinute()->withoutOverlapping();

// Shared hosting without a process manager: let cron start the queue workers every minute, each polling
// the queue for ~55 seconds. How many follows the CPU cores ("auto") or the number set under Settings;
// that is read from the database, so it only happens while the scheduler itself runs.
if (config('mailroute.queue_via_scheduler') && QueueWorkers::scheduling()) {
    QueueWorkers::register(app(Scheduler::class));
}
