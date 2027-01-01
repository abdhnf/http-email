<?php

namespace App\Livewire\Inbox;

use App\Livewire\Concerns\ListsThreads;
use App\Models\InboundEmail;
use App\Models\MailThread;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Inbox')]
class Index extends Component
{
    use ListsThreads;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    public function toggleStar(int $threadId): void
    {
        $thread = MailThread::accessibleBy(auth()->user())->findOrFail($threadId);
        $starred = $thread->inboundEmails()->where('is_starred', true)->exists();
        $starred
            ? $thread->inboundEmails()->update(['is_starred' => false])
            : $thread->inboundEmails()->latest('received_at')->first()?->update(['is_starred' => true]);
    }

    public function render()
    {
        return view('livewire.inbox.index', $this->threadList() + [
            'processing' => InboundEmail::accessibleBy(auth()->user())->where('status', 'received')->whereNull('thread_id')->count(),
        ]);
    }
}
