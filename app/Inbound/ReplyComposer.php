<?php

namespace App\Inbound;

use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\MailThread;
use App\Models\User;
use App\Routing\SendVia;
use App\Services\EmailIntake;
use App\Support\Address;
use App\Support\Clock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Builds replies and forwards for received mail, and new emails from a mailbox. They are ordinary `emails` rows, so routing,
 * quotas, failover and retries apply to them like to everything else.
 */
class ReplyComposer
{
    public const MODES = ['reply', 'reply_all', 'forward'];

    private const MAX_QUOTE_CHARS = 20000;

    /** Mail servers cut or refuse very long headers; the first id and the latest ones matter most. */
    private const MAX_REFERENCES = 20;

    public function __construct(private readonly EmailIntake $intake) {}

    /**
     * Prefilled recipients and subject.
     *
     * @return array{to: list<string>, cc: list<string>, subject: string}
     */
    public function draft(InboundEmail $email, string $mode): array
    {
        $subject = $email->subject ?? '';
        if ($mode === 'forward') {
            return ['to' => [], 'cc' => [], 'subject' => $this->prefixed('Fwd:', '/^(fwd?|tr|wg):/i', $subject)];
        }

        $to = $this->valid($email->reply_to ?: [$this->from($email)]);
        $cc = [];
        if ($mode === 'reply_all') {
            $skip = array_map(Address::mailbox(...), array_map(Address::emailOnly(...), $to));
            $skip[] = $email->mailbox->address;
            foreach ($this->valid([...($email->to ?? []), ...($email->cc ?? [])]) as $address) {
                $key = Address::mailbox(Address::emailOnly($address));
                if (! in_array($key, $skip, true)) {
                    $skip[] = $key;
                    $cc[] = $address;
                }
            }
        }

        return ['to' => $to, 'cc' => $cc, 'subject' => $this->prefixed('Re:', '/^(re|aw|sv|bls):/i', $subject)];
    }

    /**
     * @param  array{to: list<string>, cc: list<string>, subject: string, body: string, quote?: bool, files?: list<UploadedFile>, via?: string}  $input  body is HTML
     *
     * @throws AuthorizationException when the user may not reply from this mailbox
     * @throws ValidationException
     */
    public function send(InboundEmail $email, User $user, string $mode, array $input): Email
    {
        $mailbox = $email->mailbox;
        if (! in_array($mode, self::MODES, true) || ! $user->can('view_inbox') || ! $mailbox->canReply($user)) {
            throw new AuthorizationException('You cannot reply from this mailbox.');
        }

        $body = MessageHtml::clean($input['body']);

        // From and Reply-To always come from the mailbox, never from the browser.
        $payload = [
            'from' => $mailbox->sender(),
            'reply_to' => [$mailbox->address],
            'to' => $input['to'],
            'cc' => $input['cc'] ?: null,
            'subject' => trim($input['subject']) !== '' ? $input['subject'] : '(no subject)',
            'tags' => [['name' => 'source', 'value' => 'inbox']],
        ] + $this->via($user, $input['via'] ?? '');

        $payload += $mode === 'forward'
            ? $this->forwarded($email, $body)
            : $this->reply($email, $body, $input['quote'] ?? true) + ['headers' => $this->threadHeaders($email) ?: null];

        $sent = $this->intake->create($this->intake->normalize($payload), mailbox: [
            'mailbox_id' => $mailbox->id,
            'thread_id' => $email->thread_id,
            'sent_by_user_id' => $user->id,
            'inbox_mode' => $mode,
        ], uploads: $input['files'] ?? []);
        $email->thread?->touchLastMessage($sent->created_at);

        return $sent;
    }

    /**
     * A new email, which starts a conversation. It also needs the permission to send: answering is only
     * possible to somebody who wrote first, this reaches everybody.
     *
     * @param  array{to: list<string>, cc: list<string>, subject: string, body: string, files?: list<UploadedFile>, via?: string}  $input  body is HTML
     *
     * @throws AuthorizationException when the user may not write from this mailbox
     * @throws ValidationException
     */
    public function write(Mailbox $mailbox, User $user, array $input): Email
    {
        if (! $user->can('view_inbox') || ! $user->can('send_emails') || ! Mailbox::writableBy($user)->whereKey($mailbox->id)->exists()) {
            throw new AuthorizationException('You cannot write from this mailbox.');
        }

        $body = MessageHtml::clean($input['body']);
        $subject = trim($input['subject']);
        $payload = $this->intake->normalize([
            'from' => $mailbox->sender(),
            'reply_to' => [$mailbox->address],
            'to' => $input['to'],
            'cc' => $input['cc'] ?: null,
            'subject' => $subject !== '' ? $subject : '(no subject)',
            'text' => MessageHtml::toText($body),
            'html' => $body,
            'tags' => [['name' => 'source', 'value' => 'inbox']],
        ] + $this->via($user, $input['via'] ?? ''));

        return DB::transaction(function () use ($mailbox, $user, $input, $payload, $subject) {
            $thread = MailThread::create(['mailbox_id' => $mailbox->id, 'subject' => $subject ?: null, 'last_message_at' => now(), 'sent_only' => true]);

            return $this->intake->create($payload + ['headers' => ['References' => "<{$thread->reference()}>"]], mailbox: [
                'mailbox_id' => $mailbox->id,
                'thread_id' => $thread->id,
                'sent_by_user_id' => $user->id,
                'inbox_mode' => 'new',
            ], uploads: $input['files'] ?? []);
        });
    }

    /**
     * Send a message that failed once more, as it was written.
     *
     * @param  string|null  $via  see SendVia; null keeps what was chosen before
     * @return bool false when it has not failed (any more)
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function again(Email $email, User $user, ?string $via = null): bool
    {
        if (! $user->can('view_inbox') || ! $email->mailbox?->canReply($user)) {
            throw new AuthorizationException('You cannot send from this mailbox.');
        }

        $delivery = null;
        if ($via !== null) {
            $chosen = $this->via($user, $via);
            $delivery = $this->intake->delivery($chosen['provider'] ?? null, $chosen['route'] ?? null);
        }

        return $this->intake->retry($email, $delivery);
    }

    /** @return array{}|array{route: int}|array{provider: int} */
    private function via(User $user, string $choice): array
    {
        if ($choice !== '' && ! $user->can('send_emails')) {
            throw new AuthorizationException('Your role cannot choose how email is sent.');
        }

        return SendVia::payload($choice);
    }

    /** @return array<string, string> */
    private function threadHeaders(InboundEmail $email): array
    {
        $clean = fn (?string $id) => preg_replace('/[^\x21-\x7E]+|[<>]/', '', (string) $id);
        $id = $clean($email->message_id);
        if ($id === '') {
            return [];
        }

        $references = array_values(array_unique(array_filter([...array_map($clean, $email->references ?? []), $id])));
        if (count($references) > self::MAX_REFERENCES) {
            $references = [$references[0], ...array_slice($references, 1 - self::MAX_REFERENCES)];
        }

        return [
            'In-Reply-To' => "<{$id}>",
            'References' => implode(' ', array_map(fn ($r) => "<{$r}>", $references)),
        ];
    }

    /** @return array{text: string, html: string} */
    private function reply(InboundEmail $email, string $body, bool $quote): array
    {
        $out = ['text' => MessageHtml::toText($body), 'html' => $body];
        if (! $quote) {
            return $out;
        }

        // The quote is the text of the original in both parts: its own HTML could restyle or break the reply.
        $intro = 'On '.Clock::withOffset($email->received_at).", {$this->from($email)} wrote:";
        $original = $this->plainText($email);
        $lines = array_map(fn ($line) => rtrim('> '.$line), preg_split('/\r\n|\r|\n/', $original));

        return [
            'text' => "{$out['text']}\n\n{$intro}\n".implode("\n", $lines),
            'html' => $body."\n<br>\n<div>".e($intro)."</div>\n"
                .'<blockquote style="margin: 0 0 0 8px; border-left: 2px solid #ccc; padding-left: 12px">'.nl2br(e($original)).'</blockquote>',
        ];
    }

    /** @return array{text: string, html: string, attachments?: list<array<string, mixed>>} */
    private function forwarded(InboundEmail $email, string $note): array
    {
        $header = implode("\n", array_filter([
            '---------- Forwarded message ----------',
            'From: '.$this->from($email),
            'Date: '.Clock::withOffset($email->received_at),
            'Subject: '.($email->subject ?? '(no subject)'),
            'To: '.implode(', ', $email->to ?? [$email->envelope_to]),
            $email->cc ? 'Cc: '.implode(', ', $email->cc) : null,
        ]));

        $original = $this->plainText($email, null);
        $out = ['text' => ltrim(MessageHtml::toText($note)."\n\n{$header}\n\n{$original}")];
        $html = $email->html;

        foreach ($email->attachments as $i => $attachment) {
            $item = [
                'filename' => $attachment->filename,
                'content' => base64_encode((string) Storage::disk('local')->get($attachment->path)),
                'content_type' => $attachment->content_type,
            ];
            if ($item['content'] === '') {
                continue; // an empty file cannot be sent through the intake
            }
            if ($attachment->content_id && $html !== null && str_contains($html, "cid:{$attachment->content_id}")) {
                // Senders use ids that our MIME library refuses, so inline images get fresh ones.
                $item['content_id'] = "inline-{$i}@mailroute";
                $html = str_replace("cid:{$attachment->content_id}", "cid:{$item['content_id']}", $html);
            }
            $out['attachments'][] = $item;
        }

        $out['html'] = ($note !== '' ? "{$note}\n<br>\n" : '').'<div>'.nl2br(e($header))."</div><br>\n"
            .($html ?? '<div>'.nl2br(e($original)).'</div>');

        return $out;
    }

    private function plainText(InboundEmail $email, ?int $limit = self::MAX_QUOTE_CHARS): string
    {
        $text = trim((string) $email->text) !== '' ? $email->text : MimeParser::htmlToText($email->html);

        return trim($limit === null ? $text : mb_substr($text, 0, $limit));
    }

    private function from(InboundEmail $email): string
    {
        $address = (string) $email->from_email;

        return $email->from_name ? "{$this->quotedName($email->from_name)} <{$address}>" : $address;
    }

    private function quotedName(string $name): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $name).'"';
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private function valid(array $addresses): array
    {
        return array_values(array_filter($addresses, Address::isValid(...)));
    }

    private function prefixed(string $prefix, string $already, string $subject): string
    {
        return mb_substr(preg_match($already, $subject) ? $subject : trim("{$prefix} {$subject}"), 0, 900);
    }
}
