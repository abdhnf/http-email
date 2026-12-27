<?php

namespace App\Events;

use App\Models\InboundEmail;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells the open dashboards of the mailbox members that mail arrived. */
class InboxMailReceived implements ShouldBroadcastNow
{
    /** Reverb and Pusher accept this many channels per message. */
    private const MAX_CHANNELS = 100;

    /** @param  list<int>  $userIds */
    public function __construct(private readonly InboundEmail $email, private readonly array $userIds) {}

    /** Whether the dashboard has a WebSocket server to listen to. */
    public static function enabled(): bool
    {
        return config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key'));
    }

    /** Never throws: the email is already stored, and open pages also look for new mail on their own. */
    public static function announce(InboundEmail $email): void
    {
        if (! self::enabled() || $email->thread_id === null) {
            return;
        }

        try {
            $email->load(['thread', 'mailbox']);
            $email->mailbox->members()->with('role')->get()
                ->filter(fn (User $u) => $u->is_active && $u->can('view_inbox'))
                ->pluck('id')->chunk(self::MAX_CHANNELS)
                ->each(fn ($ids) => event(new self($email, $ids->values()->all())));
        } catch (Throwable $e) {
            Log::warning('New mail was not announced over WebSocket', ['inbound_email' => $email->id, 'exception' => $e::class]);
        }
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("inbox.{$id}"), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'mail';
    }

    /** Sender and subject only, never the content. */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->email->id,
            'thread' => $this->email->thread->uuid,
            'url' => route('inbox.show', $this->email->thread, absolute: false),
            'from' => mb_substr($this->email->senderLabel(), 0, 120),
            'subject' => mb_substr($this->email->subject ?? '(no subject)', 0, 200),
            'mailbox' => $this->email->mailbox->address,
        ];
    }
}
