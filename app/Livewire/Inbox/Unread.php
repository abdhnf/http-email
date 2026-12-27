<?php

namespace App\Livewire\Inbox;

use App\Models\MailThread;
use Livewire\Attributes\On;
use Livewire\Component;

/** The number of unread conversations, shown on the Inbox item of the navigation. */
class Unread extends Component
{
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    #[On('inbox-mail')]
    #[On('inbox-read')]
    public function refreshCount(): void
    {
        // Rendering again is all it takes.
    }

    public function render()
    {
        return view('livewire.inbox.unread', ['count' => MailThread::accessibleBy(auth()->user())->inFolder('inbox')->unread()->count()]);
    }
}
