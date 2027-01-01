<?php

namespace App\Livewire\Concerns;

use App\Inbound\ReplyComposer;
use Livewire\Attributes\Locked;

/** Reply and forward, for the dashboard and the Mini App. Needs ReadsThread. Who may send is checked here and in ReplyComposer. */
trait AnswersThread
{
    use WritesMail;

    #[Locked]
    public ?string $composeFor = null;

    #[Locked]
    public string $composeMode = 'reply';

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
        if ($this->composeMode !== 'forward' && ! $this->hasText()) {
            return;
        }

        $sent = $this->attempt(fn () => $composer->send($email, auth()->user(), $this->composeMode, $this->written() + ['quote' => $this->quote]));
        if ($sent === null) {
            return;
        }

        $this->open[] = $sent->id;
        $this->discard();
        $this->dispatch('toast', message: 'Queued for delivery');
    }
}
