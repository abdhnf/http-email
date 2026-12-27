<?php

namespace App\Livewire\Inbox;

use App\Inbound\MessageHtml;
use App\Inbound\ReplyComposer;
use App\Livewire\Concerns\WithAttachments;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\MailThread;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Show extends Component
{
    use WithAttachments;

    #[Locked]
    public int $threadId;

    /** Messages shown in full, by id. Only these have their body loaded. @var list<string> */
    public array $open = [];

    /** Received emails whose remote images the user asked for. @var list<string> */
    public array $images = [];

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

    public function mount(string $thread): void
    {
        $this->threadId = MailThread::accessibleBy(auth()->user())->where('uuid', $thread)->firstOrFail()->id;
        $found = $this->thread();

        $unread = $found->inboundEmails()->where('is_read', false)->pluck('id')->all();
        $this->open = array_values(array_unique([...$unread, ...$this->timeline($found)->take(-1)->pluck('id')]));
        $found->inboundEmails()->where('is_read', false)->update(['is_read' => true]);
    }

    /** Looked up through membership every time, so losing access takes effect at once. */
    private function thread(): MailThread
    {
        return MailThread::accessibleBy(auth()->user())->with('mailbox')->findOrFail($this->threadId);
    }

    public function toggle(string $id): void
    {
        if (in_array($id, $this->open, true)) {
            $this->open = array_values(array_diff($this->open, [$id]));

            return;
        }

        $this->open[] = $id;
        // Mail that arrived while this page was open is read once it is opened.
        if (Str::isUuid($id) && $this->thread()->inboundEmails()->whereKey($id)->where('is_read', false)->update(['is_read' => true])) {
            $this->dispatch('inbox-read');
        }
    }

    /** New mail somewhere: only this conversation has something to show. */
    #[On('inbox-mail')]
    public function mailArrived(string $thread = ''): void
    {
        if ($thread !== '' && $this->thread()->uuid !== $thread) {
            $this->skipRender();
        }
    }

    public function showImages(string $id): void
    {
        $this->images[] = $id;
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

    /** Received and sent messages in one list, oldest first, without bodies. */
    private function timeline(MailThread $thread): Collection
    {
        $received = $thread->inboundEmails()->select(['id', 'received_at', 'trashed_at'])->get();
        // A new answer can arrive in a trashed conversation; show it without the trashed part.
        $live = $received->whereNull('trashed_at');

        return ($live->isEmpty() ? $received : $live)->toBase()->map(fn ($e) => ['id' => $e->id, 'at' => $e->received_at, 'sent' => false])
            ->concat($thread->sentEmails()->select(['id', 'created_at'])->get()->toBase()->map(fn ($e) => ['id' => $e->id, 'at' => $e->created_at, 'sent' => true]))
            ->sortBy(fn ($m) => $m['at']->getTimestamp())->values();
    }

    /**
     * Bodies can be megabytes each, so only the open messages are read in full.
     * Not named messages(): Livewire reads validation messages from a method of that name.
     *
     * @return array{0: Collection<string, InboundEmail>, 1: Collection<string, Email>}
     */
    private function loadMessages(MailThread $thread, Collection $timeline): array
    {
        $open = array_values(array_filter($this->open, Str::isUuid(...)));
        $ids = $timeline->where('sent', false)->pluck('id');

        $received = InboundEmail::whereIn('id', $ids)->whereNotIn('id', $open)
            ->select(['id', 'thread_id', 'from_name', 'from_email', 'envelope_from', 'snippet', 'is_read', 'is_starred', 'archived_at', 'trashed_at', 'received_at'])->get()
            ->concat(InboundEmail::whereIn('id', $ids)->whereIn('id', $open)->with('attachments')->get());
        $sent = $thread->sentEmails()->whereNotIn('id', $open)->with('sentBy')
            ->select(['id', 'thread_id', 'from', 'status', 'sent_by_user_id', 'created_at'])->selectRaw('left("text", 300) as "text"')->get()
            ->concat($thread->sentEmails()->whereIn('id', $open)->with(['attachments', 'sentBy'])->get());

        return [$received->keyBy('id'), $sent->keyBy('id')];
    }

    public function render()
    {
        $thread = $this->thread();
        $timeline = $this->timeline($thread);
        [$received, $sent] = $this->loadMessages($thread, $timeline);

        return view('livewire.inbox.show', [
            'thread' => $thread,
            'messages' => $timeline->map(fn ($m) => ['sent' => $m['sent'], 'email' => $m['sent'] ? $sent[$m['id']] : $received[$m['id']]]),
            'canReply' => $thread->mailbox->canReply(auth()->user()),
            'inTrash' => $received->every(fn ($e) => $e->trashed_at !== null),
            'inArchive' => $received->every(fn ($e) => $e->archived_at !== null),
            'pending' => $sent->contains(fn ($e) => in_array($e->status, ['queued', 'sending'], true)),
        ])->title($thread->subject ?? '(no subject)');
    }
}
