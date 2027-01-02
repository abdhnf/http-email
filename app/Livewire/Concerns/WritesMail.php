<?php

namespace App\Livewire\Concerns;

use App\Inbound\MessageHtml;
use App\Models\Email;
use App\Models\Mailbox;
use App\Routing\SendVia;
use Closure;
use Illuminate\Validation\ValidationException;

/** The fields of a message from a mailbox, for answers and for new emails. */
trait WritesMail
{
    use WithAttachments;

    public string $to = '';

    public string $cc = '';

    public string $subject = '';

    /** HTML from the editor; ReplyComposer cleans it before anything is sent. */
    public string $body = '';

    /** See App\Routing\SendVia. Only offered to roles that may send emails. */
    public string $via = '';

    /** @return array<string, string> empty for roles that may only answer: their mail follows the routing rules */
    private function viaOptions(?Mailbox $mailbox): array
    {
        return auth()->user()->can('send_emails') ? SendVia::options($mailbox?->domain()) : [];
    }

    private function hasText(): bool
    {
        if (MessageHtml::isEmpty(MessageHtml::clean($this->body))) {
            $this->addError('body', 'Write a message first.');

            return false;
        }

        return true;
    }

    /** @return array{to: list<string>, cc: list<string>, subject: string, body: string, files: list<mixed>, via: string} */
    private function written(): array
    {
        // Commas inside a quoted name ("Doe, Jane" <j@x.test>) do not separate addresses.
        $list = fn (string $v) => array_values(array_filter(array_map('trim', preg_split('/[,;\n]+(?=(?:[^"]*"[^"]*")*[^"]*$)/', $v))));

        return [
            'to' => $list($this->to),
            'cc' => $list($this->cc),
            'subject' => $this->subject,
            'body' => $this->body,
            'files' => $this->attachments(),
            'via' => $this->via,
        ];
    }

    /** Null when something has to be corrected; the errors are then shown at their fields. */
    private function attempt(Closure $send): ?Email
    {
        try {
            return $send();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $field = strtok($field, '.');
                $this->addError(match ($field) {
                    'to', 'cc', 'subject' => $field,
                    'attachments' => 'files',
                    'provider', 'route' => 'via',
                    default => 'body',
                }, $messages[0]);
            }

            return null;
        }
    }
}
