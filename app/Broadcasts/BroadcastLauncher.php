<?php

namespace App\Broadcasts;

use App\Jobs\DispatchBroadcastJob;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Contact;
use App\Models\Email;
use Illuminate\Support\Facades\DB;

/**
 * Freezes the audience into broadcast_recipients and moves the campaign through
 * its statuses. Everything the dispatcher needs is snapshotted here, so later
 * edits to contacts, lists or templates cannot change a campaign in flight.
 */
final class BroadcastLauncher
{
    private const CHUNK = 1000;

    /** Builds (or rebuilds) the recipient list and returns how many were frozen. */
    public function snapshot(Broadcast $broadcast): int
    {
        DB::table('broadcast_recipients')->where('broadcast_id', $broadcast->id)->delete();

        $now = now();

        Contact::query()
            ->subscribed()
            ->when($broadcast->contact_list_id, fn ($query) => $query->whereHas(
                'lists',
                fn ($q) => $q->where('contact_lists.id', $broadcast->contact_list_id)
            ))
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($contacts) use ($broadcast, $now) {
                $rows = [];

                foreach ($contacts as $contact) {
                    $rows[] = [
                        'broadcast_id' => $broadcast->id,
                        'contact_id' => $contact->id,
                        'channel' => 'email',
                        'address' => $contact->email,
                        'name' => $contact->name,
                        'data' => $contact->custom === null || $contact->custom === []
                            ? null
                            : json_encode($contact->custom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'token' => $contact->token,
                        'status' => 'pending',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows !== []) {
                    DB::table('broadcast_recipients')->insertOrIgnore($rows);
                }
            });

        $total = DB::table('broadcast_recipients')->where('broadcast_id', $broadcast->id)->count();

        $broadcast->forceFill(['total' => $total])->save();

        return $total;
    }

    /** Freeze the audience, then send now or schedule for later. */
    public function start(Broadcast $broadcast): void
    {
        $total = $this->snapshot($broadcast);
        $scheduled = $broadcast->scheduled_at !== null && $broadcast->scheduled_at->isFuture();

        $broadcast->forceFill([
            'status' => $scheduled ? 'scheduled' : 'running',
            'started_at' => $scheduled ? null : now(),
            'finished_at' => null,
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
        ])->save();

        if ($total > 0 && ! $scheduled) {
            DispatchBroadcastJob::dispatch($broadcast->id);
        }

        if ($total === 0) {
            $broadcast->forceFill(['status' => 'completed', 'finished_at' => now()])->save();
        }
    }

    public function pause(Broadcast $broadcast): void
    {
        if ($broadcast->isRunning()) {
            $broadcast->forceFill(['status' => 'paused'])->save();
        }
    }

    public function resume(Broadcast $broadcast): void
    {
        if ($broadcast->status !== 'paused') {
            return;
        }

        $broadcast->forceFill(['status' => 'running'])->save();
        DispatchBroadcastJob::dispatch($broadcast->id);
    }

    /** Stops the campaign and cancels everything that has not been sent yet. */
    public function cancel(Broadcast $broadcast): void
    {
        if (in_array($broadcast->status, ['completed', 'canceled'], true)) {
            return;
        }

        $broadcast->forceFill(['status' => 'canceled', 'finished_at' => now()])->save();

        DB::table('broadcast_recipients')
            ->where('broadcast_id', $broadcast->id)
            ->whereIn('status', BroadcastRecipient::OPEN)
            ->update(['status' => 'canceled', 'settled_at' => now(), 'updated_at' => now()]);

        Email::query()
            ->where('broadcast_id', $broadcast->id)
            ->whereIn('status', ['queued', 'scheduled'])
            ->update(['status' => 'canceled', 'failed_reason' => 'Broadcast canceled']);
    }
}
