<?php

namespace App\Jobs;

use App\Events\InboxMailReceived;
use App\Inbound\MimeParser;
use App\Inbound\ThreadResolver;
use App\Models\InboundEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Safe to run again: attachments are replaced and the conversation of an email never changes. */
class ParseInboundEmailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(public string $inboundEmailId) {}

    public function handle(MimeParser $parser, ThreadResolver $threads): void
    {
        $email = InboundEmail::find($this->inboundEmailId);
        if (! $email || $email->status === 'parsed') {
            return;
        }

        Storage::disk('local')->deleteDirectory($email->attachmentDirectory());
        $parsed = $parser->parse($email->raw_path, $email->attachmentDirectory());

        DB::transaction(function () use ($email, $parsed, $threads) {
            $thread = $email->thread ?? $threads->resolve($email, $parsed);

            $email->attachments()->delete();
            $email->attachments()->createMany($parsed->attachments);
            $email->forceFill([
                'thread_id' => $thread->id,
                'message_id' => $parsed->messageId,
                'in_reply_to' => $parsed->inReplyTo,
                'references' => $parsed->references ?: null,
                'from_email' => $parsed->fromEmail,
                'from_name' => $parsed->fromName,
                'to' => $parsed->to ?: null,
                'cc' => $parsed->cc ?: null,
                'reply_to' => $parsed->replyTo ?: null,
                'subject' => $parsed->subject,
                'text' => $parsed->text,
                'html' => $parsed->html,
                'snippet' => $parsed->snippet,
                'auth_results' => $parsed->authResults,
                'is_automated' => $parsed->isAutomated,
                'status' => 'parsed',
                'parse_error' => null,
            ])->save();
            $thread->touchLastMessage($email->received_at);
            if ($thread->sent_only) {
                $thread->update(['sent_only' => false]);
            }
        });

        InboxMailReceived::announce($email);
        NotifyInboundTelegramJob::dispatchFor($email);
    }

    /** Unreadable mail still shows up in the inbox, with its .eml to download. */
    public function failed(?Throwable $e): void
    {
        $email = InboundEmail::find($this->inboundEmailId);
        if (! $email || $email->status === 'parsed') {
            return;
        }

        DB::transaction(function () use ($email, $e) {
            $email->thread_id ??= app(ThreadResolver::class)->create($email, null)->id;
            $email->forceFill([
                'status' => 'failed',
                'parse_error' => mb_substr(MimeParser::clean($e?->getMessage() ?? 'Parsing failed'), 0, 2000),
            ])->save();
        });

        InboxMailReceived::announce($email);
    }
}
