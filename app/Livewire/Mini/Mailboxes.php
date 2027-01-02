<?php

namespace App\Livewire\Mini;

use App\Models\Mailbox;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The addresses and who can open them. Shows no mail: that takes membership, as everywhere. */
#[Layout('layouts::mini', ['bar' => 'Mailboxes'])]
#[Title('Mailboxes')]
class Mailboxes extends Component
{
    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_mailboxes');
    }

    /** See resources/js/mini.js: the page comes back from the history as it was before the members were changed. */
    #[On('mini-back')]
    public function refresh(): void
    {
        // Rendering again is all it takes.
    }

    public function render()
    {
        return view('livewire.mini.mailboxes', [
            'mailboxes' => Mailbox::with(['members' => fn ($q) => $q->orderBy('name')])->orderBy('address')->get(),
            'readsMail' => auth()->user()->can('view_inbox'),
        ]);
    }
}
