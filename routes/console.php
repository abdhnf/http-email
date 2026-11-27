<?php

use App\Jobs\DispatchBroadcastJob;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\Email;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Routing\QuotaManager;
use Illuminate\Support\Facades\Artisan;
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

Schedule::command('emails:prune')->dailyAt('03:00');
Schedule::command('broadcasts:tick')->everyMinute()->withoutOverlapping();

// Shared hosting without a process manager: let cron start a worker every
// minute that polls the queue for ~55 seconds, so mail still goes out quickly.
if (config('mailroute.queue_via_scheduler')) {
    Schedule::command('queue:work --queue=emails,default --sleep=2 --max-time=55 --tries=4')
        ->everyMinute()
        ->withoutOverlapping(2)
        ->runInBackground();
}
