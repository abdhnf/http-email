<?php

namespace App\Livewire\Inbox;

use App\Inbound\MessageHtml;
use App\Inbound\ReplyComposer;
use App\Livewire\Concerns\ReadsThread;
use App\Livewire\Concerns\WithAttachments;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use ReadsThread, WithAttachments;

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

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    public function toggleStar(string $id): void
    {
        $email = $this->thread()->inboundEmails()->findOrFail($id);
        $email->update(['is_starred' => ! $email->is_starred]);
    }

    public function markUnread()
    {
        $this->thread()->inboundEmails()->latest('received_at')->first()?->update(['is_read' => false]);

        return $this->back('Marked as unread');
    }

    public function archive()
    {
        $this->thread()->inboundEmails()->update(['archived_at' => now()]);

        return $this->back('Conversation archived');
    }

    public function trash()
    {
        $this->thread()->inboundEmails()->update(['trashed_at' => now()]);

        return $this->back('Moved to trash');
    }

    /** From the archive or the trash back to the inbox. */
    public function restore(): void
    {
        $this->thread()->inboundEmails()->update(['archived_at' => null, 'trashed_at' => null]);
        $this->dispatch('toast', message: 'Moved to the inbox');
    }

    private function back(string $message)
    {
        session()->flash('toast', $message);

        return $this->redirectRoute('inbox', navigate: true);
    }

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

    public function render()
    {
        $data = $this->conversation();
        $emails = $data['messages']->groupBy(fn ($m) => $m['sent'] ? 'sent' : 'received')->map->pluck('email');
        $received = $emails->get('received', collect());

        return view('livewire.inbox.show', $data + [
            'canReply' => $data['thread']->mailbox->canReply(auth()->user()),
            'inTrash' => $received->every(fn ($e) => $e->trashed_at !== null),
            'inArchive' => $received->every(fn ($e) => $e->archived_at !== null),
            'pending' => $emails->get('sent', collect())->contains(fn ($e) => in_array($e->status, ['queued', 'sending'], true)),
        ])->title($data['thread']->subject ?? '(no subject)');
    }
}
