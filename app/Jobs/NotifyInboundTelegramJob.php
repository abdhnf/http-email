<?php

namespace App\Jobs;

use App\Inbound\Telegram;
use App\Inbound\TelegramContent;
use App\Inbound\TelegramReply;
use App\MiniApp\MiniApp;
use App\Models\InboundEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Throwable;

/** Tells a Telegram chat, or the mailbox's own topic in it, that mail arrived. */
class NotifyInboundTelegramJob implements ShouldQueue
{
    use Queueable;

    /** Telegram allows 4096 characters in a simple message; the rest is for the lines around the text. */
    private const BASIC_CHARS = 3900;

    /** Attachments named in the message. */
    private const FILES = 10;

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
        $email = InboundEmail::with(['mailbox', 'thread', 'attachments'])->find($this->inboundEmailId);
        if (! $email || ! $email->mailbox?->telegram_chat_id || ! $telegram->configured()) {
            return;
        }

        $reply = $this->send($telegram, $email);

        if (! $reply->ok && $this->job && $this->job->getConnectionName() !== 'sync' && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 300);
        }
    }

    /** With the whole text when the mailbox allows it; in a simpler form when Telegram does not take that one. */
    private function send(Telegram $telegram, InboundEmail $email): TelegramReply
    {
        [$chat, $topic] = [$email->mailbox->telegram_chat_id, $email->mailbox->telegram_topic_id];
        $subject = e(mb_substr($email->subject ?? '(no subject)', 0, 300));
        $details = $this->details($email);
        $mini = app(MiniApp::class)->threadLink($email->thread);
        $links = ($mini ? '<a href="'.e($mini).'">Open in Telegram</a> · ' : '').'<a href="'.e(route('inbox.show', $email->thread)).'">Open in mailroute</a>';
        $notice = "<b>{$subject}</b>\n".implode("\n", $details);

        if (! $email->mailbox->telegram_content) {
            return $telegram->send($chat, "{$notice}\n\n{$links}", $topic);
        }

        $content = TelegramContent::of($email->html, $email->text);
        $reply = $telegram->sendRich($chat, "<h3>{$subject}</h3><p>".implode('<br>', $details).'</p><hr/>'
            .($content->isEmpty() ? '<p><i>This email has no text.</i></p>' : $content->rich())
            .'<hr/><p>'.($content->truncated ? 'This email is longer than Telegram allows. ' : '')."{$links}</p>", $topic);

        if ($reply->contentRefused()) {
            [$text, $cut] = $content->basic(self::BASIC_CHARS - TelegramContent::units(strip_tags($notice)));
            $reply = $telegram->send($chat, "{$notice}\n\n".($text === '' ? '<i>This email has no text.</i>' : $text)
                ."\n\n".($cut ? 'There is more. ' : '')."{$links}", $topic);
        }

        return $reply->contentRefused() ? $telegram->send($chat, "{$notice}\n\n{$links}", $topic) : $reply;
    }

    /** @return list<string> lines of HTML about the email */
    private function details(InboundEmail $email): array
    {
        $sender = $email->from_name ? "{$email->from_name} <{$email->from_email}>" : $email->senderLabel();
        $files = $email->attachments->take(self::FILES)->map(fn ($a) => mb_strimwidth($a->filename, 0, 80, '…').' ('.Number::fileSize($a->size).')');
        $more = $email->attachments->count() - $files->count();

        return array_values(array_filter([
            '<b>From:</b> '.e(mb_substr($sender, 0, 300)),
            '<b>To:</b> '.e($email->mailbox->address),
            $files->isEmpty() ? null : '<b>Attachments:</b> '.e($files->implode(', ').($more > 0 ? " and {$more} more" : '')),
            $email->failedDmarc() ? '<b>Warning:</b> this may not come from the sender shown (DMARC check failed).' : null,
        ]));
    }
}
