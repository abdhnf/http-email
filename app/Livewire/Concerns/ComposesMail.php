<?php

namespace App\Livewire\Concerns;

use App\Inbound\ReplyComposer;
use App\Models\Email;
use App\Models\Mailbox;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** A new email from one of the user's mailboxes, for the dashboard and the Mini App. */
trait ComposesMail
{
    use WritesMail;

    /** ID of the mailbox it is sent from. */
    public string $mailbox = '';

    #[Locked]
    public bool $sent = false;

    abstract private function done(Email $email);

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
        $this->authorize('send_emails');
    }

    public function mount(): void
    {
        $mailboxes = $this->mailboxes();
        abort_if($mailboxes->isEmpty(), 403);

        $wanted = $mailboxes->firstWhere('id', (int) request()->query('mailbox'));
        $this->mailbox = (string) ($wanted ?? $mailboxes->first())->id;
    }

    /** @return Collection<int, Mailbox> */
    private function mailboxes(): Collection
    {
        return Mailbox::writableBy(auth()->user())->orderBy('address')->get();
    }

    /** @return array<string, mixed> for the view */
    private function form(): array
    {
        $mailboxes = $this->mailboxes();

        return ['mailboxes' => $mailboxes, 'viaOptions' => $this->viaOptions($mailboxes->firstWhere('id', (int) $this->mailbox))];
    }

    public function send(ReplyComposer $composer)
    {
        if ($this->sent) {
            return null; // second click while the page is being left
        }

        $mailbox = $this->mailboxes()->firstWhere('id', (int) $this->mailbox);
        abort_if($mailbox === null, 403);

        $this->validate(['body' => ['nullable', 'string', 'max:200000']]);
        $email = $this->hasText() ? $this->attempt(fn () => $composer->write($mailbox, auth()->user(), $this->written())) : null;
        if ($email === null) {
            return null;
        }

        $this->sent = true;
        $this->forgetAttachments();

        return $this->done($email);
    }
}
