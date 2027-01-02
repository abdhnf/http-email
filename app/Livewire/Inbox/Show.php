<?php

namespace App\Livewire\Inbox;

use App\Livewire\Concerns\AnswersThread;
use App\Livewire\Concerns\ReadsThread;
use App\Livewire\Concerns\SortsThread;
use Livewire\Component;

class Show extends Component
{
    use AnswersThread, ReadsThread, SortsThread;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    private function leave(string $message)
    {
        session()->flash('toast', $message);

        return $this->redirectRoute('inbox', navigate: true);
    }

    public function render()
    {
        $data = $this->withAnswers($this->conversation());

        return view('livewire.inbox.show', $data)->title($data['thread']->subject ?? '(no subject)');
    }
}
