<?php

namespace App\Livewire\Mini;

use App\Livewire\Concerns\ListsThreads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::mini', ['bar' => 'Inbox'])]
#[Title('Inbox')]
class Inbox extends Component
{
    use ListsThreads;

    /** Beside a conversation on a wide screen, see layouts/mini, instead of a page of its own. */
    #[Locked]
    public bool $aside = false;

    public static function placeholder(): string
    {
        return '<div><p role="status" class="px-1 py-3 text-sm text-muted-foreground">Loading conversations…</p></div>';
    }

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    public function render()
    {
        return view('livewire.mini.inbox', $this->threadList() + ['managesMailboxes' => auth()->user()->can('manage_mailboxes')]);
    }
}
