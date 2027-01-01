<?php

namespace App\Livewire\Concerns;

use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\MailThread;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/** One conversation, for the dashboard and the Mini App. Not found for everybody who is not in its mailbox. */
trait ReadsThread
{
    #[Locked]
    public int $threadId;

    /** Messages shown in full, by id. Only these have their body loaded. @var list<string> */
    public array $open = [];

    /** Received emails whose remote images the user asked for. @var list<string> */
    public array $images = [];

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

    /** @return array<string, mixed> for the view; `messages` is a list of ['sent' => bool, 'email' => Email|InboundEmail] */
    private function conversation(): array
    {
        $thread = $this->thread();
        $timeline = $this->timeline($thread);
        [$received, $sent] = $this->loadMessages($thread, $timeline);

        return [
            'thread' => $thread,
            'messages' => $timeline->map(fn ($m) => ['sent' => $m['sent'], 'email' => $m['sent'] ? $sent[$m['id']] : $received[$m['id']]]),
            'canReply' => $thread->mailbox->canReply(auth()->user()),
            'inTrash' => $received->isNotEmpty() && $received->every(fn ($e) => $e->trashed_at !== null),
            'inArchive' => $received->isNotEmpty() && $received->every(fn ($e) => $e->archived_at !== null),
            'unanswered' => $received->isEmpty(),
            'pending' => $sent->contains(fn ($e) => in_array($e->status, ['queued', 'sending'], true)),
        ];
    }
}
