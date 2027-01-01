<?php

namespace App\Livewire\Mini;

use App\Livewire\Concerns\ListsThreads;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::mini', ['bar' => 'Inbox'])]
#[Title('Inbox')]
class Inbox extends Component
{
    use ListsThreads;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    public function render()
    {
        return view('livewire.mini.inbox', $this->threadList());
    }
}
