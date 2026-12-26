<?php

namespace App\Inbound;

use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\MailThread;

/**
 * Finds the conversation an email belongs to, from In-Reply-To and References, within one mailbox.
 * Subjects are never compared: unrelated mail often shares one ("Invoice", "Hello").
 */
class ThreadResolver
{
    /** Call inside a transaction: the mailbox row is locked so two workers cannot split one conversation. */
    public function resolve(InboundEmail $email, ParsedEmail $parsed): MailThread
    {
        Mailbox::whereKey($email->mailbox_id)->lockForUpdate()->first();

        // Closest ancestor first.
        $ids = array_values(array_unique(array_filter([$parsed->inReplyTo, ...array_reverse($parsed->references)])));

        return $this->fromInbound($email->mailbox_id, $ids)
            ?? $this->fromSent($email->mailbox_id, $ids)
            ?? $this->create($email, $parsed->subject);
    }

    public function create(InboundEmail $email, ?string $subject): MailThread
    {
        return MailThread::create([
            'mailbox_id' => $email->mailbox_id,
            'subject' => $subject,
            'last_message_at' => $email->received_at,
        ]);
    }

    /** @param  list<string>  $ids */
    private function fromInbound(int $mailboxId, array $ids): ?MailThread
    {
        if ($ids === []) {
            return null;
        }

        $threads = InboundEmail::where('mailbox_id', $mailboxId)
            ->whereIn('message_id', $ids)
            ->whereNotNull('thread_id')
            ->orderByDesc('received_at')
            ->pluck('thread_id', 'message_id');

        return $this->first($ids, $threads->all());
    }

    /**
     * Some providers return an internal id instead of the Message-ID, so this can miss. The next reply
     * usually carries the original Message-ID in References and matches above.
     *
     * @param  list<string>  $ids
     */
    private function fromSent(int $mailboxId, array $ids): ?MailThread
    {
        if ($ids === []) {
            return null;
        }

        $threads = Email::where('mailbox_id', $mailboxId)
            ->whereNotNull('thread_id')
            ->whereIn('provider_message_id', array_merge($ids, array_map(fn ($id) => "<{$id}>", $ids)))
            ->get(['provider_message_id', 'thread_id'])
            ->mapWithKeys(fn (Email $e) => [trim($e->provider_message_id, '<>') => $e->thread_id]);

        return $this->first($ids, $threads->all());
    }

    private function first(array $ids, array $threads): ?MailThread
    {
        foreach ($ids as $id) {
            if (isset($threads[$id])) {
                return MailThread::find($threads[$id]);
            }
        }

        return null;
    }
}
