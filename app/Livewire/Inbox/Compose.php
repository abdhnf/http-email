<?php

namespace App\Livewire\Inbox;

use App\Livewire\Concerns\ComposesMail;
use App\Models\Email;
use App\Models\MailThread;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('New email')]
class Compose extends Component
{
    use ComposesMail;

    private function done(Email $email)
    {
        session()->flash('toast', 'Queued for delivery');

        return $this->redirectRoute('inbox.show', MailThread::findOrFail($email->thread_id), navigate: true);
    }

    public function render()
    {
        return view('livewire.inbox.compose', ['mailboxes' => $this->mailboxes()]);
    }
}
