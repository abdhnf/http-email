<?php

namespace App\Livewire\Mini;

use App\Livewire\Concerns\AnswersThread;
use App\Livewire\Concerns\ReadsThread;
use App\Livewire\Concerns\SortsThread;
use App\MiniApp\MiniApp;
use Illuminate\Support\Facades\URL;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Renderless;
use Livewire\Component;

#[Layout('layouts::mini', ['split' => true])]
class Thread extends Component
{
    use AnswersThread, ReadsThread, SortsThread;

    private const FILE_MINUTES = 5;

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('view_inbox');
    }

    /** An address Telegram's downloader can open without our cookies, made at the moment it is needed. */
    #[Renderless]
    public function fileUrl(string $email, int $attachment): string
    {
        $file = $this->thread()->inboundEmails()->findOrFail($email)->attachments()->findOrFail($attachment);

        return MiniApp::url(URL::temporarySignedRoute('mini.attachment', now()->addMinutes(self::FILE_MINUTES),
            ['user' => auth()->id(), 'email' => $email, 'attachment' => $file->id], absolute: false));
    }

    /** Done by resources/js/mini.js, which goes back in the history to the folder and search the user came from. */
    private function leave(string $message): void
    {
        $this->dispatch('mini-leave', message: $message);
    }

    public function render()
    {
        $data = $this->withAnswers($this->conversation());

        return view('livewire.mini.thread', $data)->title($data['thread']->subject ?? '(no subject)');
    }
}
