<?php

namespace App\Livewire\Mini;

use App\Livewire\Concerns\ComposesMail;
use App\Models\Email;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::mini', ['bar' => 'New email'])]
#[Title('New email')]
class Compose extends Component
{
    use ComposesMail;

    /** Back to the list, see resources/js/mini.js. */
    private function done(Email $email): void
    {
        $this->dispatch('mini-leave', message: 'Queued for delivery. You find it under Sent.');
    }

    public function render()
    {
        return view('livewire.mini.compose', ['mailboxes' => $this->mailboxes()]);
    }
}
