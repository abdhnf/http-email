<?php

namespace App\Livewire\Mini;

use App\Livewire\Concerns\GrantsAccess;
use App\Models\Mailbox;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** The members of one mailbox. Everything else about a mailbox is set in the dashboard. */
#[Layout('layouts::mini')]
class Members extends Component
{
    use GrantsAccess;

    #[Locked]
    public int $mailboxId;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_mailboxes');
    }

    public function mount(int $mailbox): void
    {
        $found = Mailbox::with('members')->findOrFail($mailbox);
        $this->mailboxId = $found->id;
        $this->readAccess($found);
    }

    /** Back to the list, see resources/js/mini.js. */
    public function save(): void
    {
        $this->validate($this->accessRules());
        $this->saveAccess(Mailbox::findOrFail($this->mailboxId));
        $this->dispatch('mini-leave', message: 'Members saved');
    }

    public function render()
    {
        $mailbox = Mailbox::findOrFail($this->mailboxId);

        return view('livewire.mini.members', ['mailbox' => $mailbox, 'people' => $this->people()])->title($mailbox->address);
    }
}
