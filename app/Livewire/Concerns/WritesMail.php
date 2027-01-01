<?php

namespace App\Livewire\Concerns;

use App\Inbound\MessageHtml;
use App\Models\Email;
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

    private function hasText(): bool
    {
        if (MessageHtml::isEmpty(MessageHtml::clean($this->body))) {
            $this->addError('body', 'Write a message first.');

            return false;
        }

        return true;
    }

    /** @return array{to: list<string>, cc: list<string>, subject: string, body: string, files: list<mixed>} */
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
                    default => 'body',
                }, $messages[0]);
            }

            return null;
        }
    }
}
