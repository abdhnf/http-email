<?php

namespace App\Livewire\Concerns;

use App\Inbound\MessageHtml;
use App\Inbound\ReplyComposer;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Reply and forward, for the dashboard and the Mini App. Needs ReadsThread. Who may send is checked here and in ReplyComposer. */
trait AnswersThread
{
    use WithAttachments;

    #[Locked]
    public ?string $composeFor = null;

    #[Locked]
    public string $composeMode = 'reply';

    public string $to = '';

    public string $cc = '';

    public string $subject = '';

    /** HTML from the editor; ReplyComposer cleans it before anything is sent. */
    public string $body = '';

    public bool $quote = true;

    public function compose(string $id, string $mode, ReplyComposer $composer): void
    {
        $thread = $this->thread();
        abort_unless(in_array($mode, ReplyComposer::MODES, true) && $thread->mailbox->canReply(auth()->user()), 403);

        $email = $thread->inboundEmails()->findOrFail($id);
        $draft = $composer->draft($email->setRelation('mailbox', $thread->mailbox), $mode);

        $this->composeFor = $email->id;
        $this->composeMode = $mode;
        $this->to = implode(', ', $draft['to']);
        $this->cc = implode(', ', $draft['cc']);
        $this->subject = $draft['subject'];
        $this->quote = true;
        $this->resetErrorBag();
        $this->dispatch('composer-opened');
    }

    public function discard(): void
    {
        $this->forgetAttachments();
        $this->reset('composeFor', 'composeMode', 'to', 'cc', 'subject', 'body', 'quote');
        $this->resetErrorBag();
    }

    public function send(ReplyComposer $composer): void
    {
        if ($this->composeFor === null) {
            return; // second click on a form that was already sent
        }

        $thread = $this->thread();
        abort_unless($thread->mailbox->canReply(auth()->user()), 403);
        $email = $thread->inboundEmails()->with('attachments')->findOrFail($this->composeFor);

        $this->validate(['body' => ['nullable', 'string', 'max:200000']]);
        if ($this->composeMode !== 'forward' && MessageHtml::isEmpty(MessageHtml::clean($this->body))) {
            $this->addError('body', 'Write a message first.');

            return;
        }

        // Commas inside a quoted name ("Doe, Jane" <j@x.test>) do not separate addresses.
        $list = fn (string $v) => array_values(array_filter(array_map('trim', preg_split('/[,;\n]+(?=(?:[^"]*"[^"]*")*[^"]*$)/', $v))));

        try {
            $sent = $composer->send($email, auth()->user(), $this->composeMode, [
                'to' => $list($this->to),
                'cc' => $list($this->cc),
                'subject' => $this->subject,
                'body' => $this->body,
                'quote' => $this->quote,
                'files' => $this->attachments(),
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $field = strtok($field, '.');
                $this->addError(match ($field) {
                    'to', 'cc', 'subject' => $field,
                    'attachments' => 'files',
                    default => 'body',
                }, $messages[0]);
            }

            return;
        }

        $this->open[] = $sent->id;
        $this->discard();
        $this->dispatch('toast', message: 'Queued for delivery');
    }
}
