<?php

namespace App\Livewire;

use App\Auth\Backoff;
use App\Auth\ConfirmedIdentity;
use App\Auth\SignInMethods;
use App\Http\Controllers\GoogleLoginController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The step before the account page. */
#[Title('Confirm it is you')]
class ConfirmIdentity extends Component
{
    public string $password = '';

    /** Google could not answer from its own session, so the next try shows its sign-in page. */
    #[Locked]
    public bool $openGoogle = false;

    public function mount()
    {
        if (ConfirmedIdentity::holds($this->user())) {
            return $this->redirectRoute('account', navigate: true);
        }
        $this->openGoogle = (bool) session('google_needs_screen');
    }

    public function confirm()
    {
        abort_unless($this->passwordAllowed(), 403);
        $this->validate(['password' => 'required']);

        $tries = new Backoff('confirm-password:'.$this->user()->id, free: 5, firstPause: 30, maxPause: 900);
        if ($wait = $tries->attempt()) {
            throw ValidationException::withMessages(['password' => 'Too many tries. Try again in '.Backoff::describe($wait).'.']);
        }
        if (! Hash::check($this->password, $this->user()->password)) {
            throw ValidationException::withMessages(['password' => 'This is not your password.']);
        }
        $tries->clear();
        $this->reset('password');
        ConfirmedIdentity::remember($this->user());

        return $this->redirectRoute('account', navigate: true);
    }

    public function google(SignInMethods $methods)
    {
        abort_unless($this->googleAllowed(), 403);

        return $this->redirect(GoogleLoginController::confirm($methods, $this->user(), silent: ! $this->openGoogle));
    }

    private function googleAllowed(): bool
    {
        return $this->user()->google_id !== null && app(SignInMethods::class)->google();
    }

    /** With password sign-in off, only somebody without Google still needs it. */
    private function passwordAllowed(): bool
    {
        return app(SignInMethods::class)->password() || ! $this->googleAllowed();
    }

    private function user(): User
    {
        return Auth::user();
    }

    public function render()
    {
        return view('livewire.confirm-identity', [
            'user' => $this->user(),
            'google' => $this->googleAllowed(),
            'passwordForm' => $this->passwordAllowed(),
        ]);
    }
}
