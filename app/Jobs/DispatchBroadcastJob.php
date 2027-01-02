<?php

namespace App\Jobs;

use App\Broadcasts\TemplateRenderer;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Setting;
use App\Services\EmailIntake;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Drips a running campaign into the email queue.
 *
 * One pass: reconcile finished sends, claim a bounded batch of pending
 * recipients, render one email per recipient, then ask to be called again
 * while work remains. SendEmailJob still owns providers, quotas and failover.
 */
class DispatchBroadcastJob implements ShouldQueue
{
    use Queueable;

    public const BATCH_MAX = 200;

    public const REFILL_DELAY_SECONDS = 30;

    /** How often to look back at in-flight emails while the queue drains them. */
    public const RECONCILE_DELAY_SECONDS = 120;

    /** A claimed recipient without an email after this long was abandoned by a dead worker. */
    public const STALE_CLAIM_MINUTES = 5;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public string $broadcastId)
    {
        $this->onQueue('default');
    }

    public function handle(TemplateRenderer $renderer, EmailIntake $intake): void
    {
        $broadcast = Broadcast::find($this->broadcastId);

        if (! $broadcast || ! $broadcast->isRunning()) {
            return;
        }

        $this->reconcile($broadcast);

        if ($this->isFinished($broadcast)) {
            $this->complete($broadcast);

            return;
        }

        $budget = $this->budget($broadcast);

        if ($budget > 0) {
            $this->dispatchBatch($broadcast, $budget, $renderer, $intake);
            $this->reconcile($broadcast);
        }

        if ($this->isFinished($broadcast)) {
            $this->complete($broadcast);

            return;
        }

        $this->scheduleNextPass($broadcast);
    }

    private function budget(Broadcast $broadcast): int
    {
        $inFlight = DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->where('status', 'queued')
            ->count();

        $room = max(1, (int) $broadcast->window) - $inFlight;

        if ($room <= 0) {
            return 0;
        }

        $perMinute = $broadcast->per_minute ?? Setting::get('broadcast_per_minute');

        if ($perMinute !== null && (int) $perMinute > 0) {
            $recent = DB::table('broadcast_recipients')
                ->where('broadcast_id', $broadcast->id)
                ->where('queued_at', '>=', now()->subMinute())
                ->count();

            $room = min($room, max(0, (int) $perMinute - $recent));
        }

        return max(0, min($room, self::BATCH_MAX));
    }

    private function dispatchBatch(Broadcast $broadcast, int $budget, TemplateRenderer $renderer, EmailIntake $intake): void
    {
        // Claim first, in a transaction, so parallel ticks cannot send the same recipient twice.
        $ids = DB::transaction(function () use ($broadcast, $budget) {
            $ids = DB::table('broadcast_recipients')
                ->where('broadcast_id', $broadcast->id)
                ->where('status', 'pending')
                ->orderBy('id')
                ->limit($budget)
                ->lock('for update skip locked')
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                DB::table('broadcast_recipients')->whereIn('id', $ids)->update([
                    'status' => 'queued',
                    'queued_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $ids;
        });

        if ($ids->isEmpty()) {
            return;
        }

        $recipients = BroadcastRecipient::with('contact')->whereIn('id', $ids)->orderBy('id')->get();

        foreach ($recipients as $recipient) {
            $this->dispatchOne($broadcast, $recipient, $renderer, $intake);
        }
    }

    private function dispatchOne(Broadcast $broadcast, BroadcastRecipient $recipient, TemplateRenderer $renderer, EmailIntake $intake): void
    {
        // Someone who unsubscribed after the snapshot must not receive the campaign.
        if ($recipient->contact !== null && ! $recipient->contact->isSubscribed()) {
            $recipient->forceFill(['status' => 'skipped', 'error' => 'Unsubscribed before sending', 'settled_at' => now()])->save();

            return;
        }

        try {
            $rendered = $broadcast->renderFor($recipient, $renderer);
            $unsubscribeUrl = $recipient->unsubscribeUrl();

            [$html, $text] = $this->withFooter($rendered->html, $rendered->text, $unsubscribeUrl);

            $payload = $intake->normalize([
                'from' => $broadcast->from,
                'to' => [$recipient->address],
                'reply_to' => $broadcast->reply_to ?: null,
                'subject' => $rendered->subject,
                'html' => $html,
                'text' => $text,
                'headers' => [
                    'List-Unsubscribe' => "<{$unsubscribeUrl}>",
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                ],
                'tags' => array_merge(
                    [['name' => 'broadcast', 'value' => (string) $broadcast->id]],
                    $broadcast->tags ?? []
                ),
            ]);

            if ($broadcast->provider_id !== null) {
                // Not checked again per recipient: SendEmailJob fails the email when this provider was paused or deleted.
                $payload['delivery'] = ['provider_id' => (int) $broadcast->provider_id, 'route' => null];
            }

            $email = $intake->create($payload, null, null, $broadcast->route);
            $email->forceFill(['broadcast_id' => $broadcast->id])->save();

            $recipient->forceFill(['email_id' => $email->id, 'error' => null, 'status' => 'queued'])->save();
        } catch (Throwable $e) {
            report($e);

            $recipient->forceFill([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 1000),
                'settled_at' => now(),
            ])->save();
        }
    }

    /**
     * Adds a compliance footer when the template does not place the link itself.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function withFooter(?string $html, ?string $text, string $unsubscribeUrl): array
    {
        $line = trim((string) Setting::get('broadcast_footer'));
        $line = $line !== '' ? $line : 'Anda menerima email ini karena terdaftar pada daftar kontak kami.';

        if ($html !== null && ! str_contains($html, $unsubscribeUrl)) {
            $html .= '<p style="margin:24px 0 0;font-size:12px;color:#64748b">'
                .e($line).' <a href="'.e($unsubscribeUrl).'">Berhenti berlangganan</a>.</p>';
        }

        if ($text !== null && ! str_contains($text, $unsubscribeUrl)) {
            $text .= "\n\nBerhenti berlangganan: {$unsubscribeUrl}";
        }

        return [$html, $text];
    }

    /** Copies the outcome of each email back onto its recipient row. */
    private function reconcile(Broadcast $broadcast): void
    {
        DB::update(
            "update broadcast_recipients r
                set status = case e.status
                        when 'sent' then 'sent'
                        when 'failed' then 'failed'
                        when 'canceled' then 'canceled'
                        else r.status end,
                    error = coalesce(e.failed_reason, r.error),
                    settled_at = now(),
                    updated_at = now()
              from emails e
             where r.email_id = e.id
               and r.broadcast_id = ?
               and r.status = 'queued'
               and e.status in ('sent', 'failed', 'canceled')",
            [$broadcast->id]
        );

        // A worker that died between "claimed" and "email created" leaves these behind.
        DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->where('status', 'queued')
            ->whereNull('email_id')
            ->where('queued_at', '<', now()->subMinutes(self::STALE_CLAIM_MINUTES))
            ->update(['status' => 'pending', 'queued_at' => null]);

        $counts = DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status');

        $broadcast->forceFill([
            'total' => (int) $counts->sum(),
            'sent' => (int) ($counts['sent'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
            'skipped' => (int) ($counts['skipped'] ?? 0),
        ])->save();
    }

    private function isFinished(Broadcast $broadcast): bool
    {
        return ! DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->whereIn('status', BroadcastRecipient::OPEN)
            ->exists();
    }

    private function complete(Broadcast $broadcast): void
    {
        $broadcast->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
    }

    private function scheduleNextPass(Broadcast $broadcast): void
    {
        if ($this->job === null || $this->job->getConnectionName() === 'sync') {
            return;
        }

        $pending = DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->where('status', 'pending')
            ->exists();

        $open = $pending || DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->where('status', 'queued')
            ->exists();

        if (! $open) {
            return;
        }

        // Refill quickly while rows wait; poll slowly while the mail jobs finish,
        // because only their outcome can move a recipient to sent or failed.
        $delay = $pending ? self::REFILL_DELAY_SECONDS : self::RECONCILE_DELAY_SECONDS;

        self::dispatch($this->broadcastId)->delay(now()->addSeconds($delay));
    }
}
