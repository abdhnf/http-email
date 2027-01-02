<?php

namespace App\Livewire\Concerns;

use App\Inbound\ReplyComposer;
use App\Routing\SendVia;
use Illuminate\Validation\ValidationException;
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

    /** "Send via" of the messages that failed, by id. @var array<string, string> */
    public array $again = [];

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
        $this->reset('composeFor', 'composeMode', 'to', 'cc', 'subject', 'body', 'quote', 'via');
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

    /** Another try for a message that failed, through the provider or route chosen next to it. */
    public function sendAgain(string $id, ReplyComposer $composer): void
    {
        $email = $this->thread()->sentEmails()->findOrFail($id);
        $via = auth()->user()->can('send_emails') ? ($this->again[$id] ?? '') : null;

        try {
            $queued = $composer->again($email, auth()->user(), $via);
        } catch (ValidationException) {
            $this->dispatch('toast', type: 'error', message: 'This route or provider is not available any more. Choose another one.');

            return;
        }

        unset($this->again[$id]);
        $this->dispatch('toast', message: $queued ? 'Queued for delivery' : 'This message is already on its way');
    }

    /**
     * What the forms need on top of conversation().
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withAnswers(array $data): array
    {
        foreach ($data['messages'] as ['sent' => $sent, 'email' => $email]) {
            if ($sent && $email->status === 'failed' && in_array($email->id, $this->open, true)) {
                $this->again[$email->id] ??= SendVia::of($email);
            }
        }

        return $data + ['viaOptions' => $data['canReply'] ? $this->viaOptions($data['thread']->mailbox) : []];
    }
}
