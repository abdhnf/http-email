<?php

namespace App\Jobs;

use App\Inbound\Telegram;
use App\Models\InboundEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Tells a Telegram chat, or the mailbox's own topic in it, that mail arrived: sender, subject and a link, never the content. */
class NotifyInboundTelegramJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(public string $inboundEmailId) {}

    /** Queue a notification when the mailbox has a chat. Never throws: the email matters more. */
    public static function dispatchFor(InboundEmail $email): void
    {
        try {
            if ($email->mailbox?->telegram_chat_id && app(Telegram::class)->configured()) {
                self::dispatch($email->id)->afterCommit();
            }
        } catch (Throwable $e) {
            Log::warning('Telegram notification was not queued', ['inbound_email' => $email->id, 'exception' => $e::class]);
        }
    }

    public function handle(Telegram $telegram): void
    {
        $email = InboundEmail::with(['mailbox', 'thread'])->find($this->inboundEmailId);
        if (! $email || ! $email->mailbox?->telegram_chat_id || ! $telegram->configured()) {
            return;
        }

        $sender = $email->from_name ? "{$email->from_name} <{$email->from_email}>" : $email->senderLabel();
        $sent = $telegram->send($email->mailbox->telegram_chat_id, implode("\n", [
            '<b>'.e($email->mailbox->address).'</b>',
            'From: '.e(mb_substr($sender, 0, 300)),
            'Subject: '.e(mb_substr($email->subject ?? '(no subject)', 0, 300)),
            '<a href="'.e(route('inbox.show', $email->thread)).'">Open in mailroute</a>',
        ]), $email->mailbox->telegram_topic_id);

        if (! $sent && $this->job && $this->job->getConnectionName() !== 'sync' && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }
}
