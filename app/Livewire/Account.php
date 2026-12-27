<?php

namespace App\Livewire;

use App\Auth\Backoff;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Everybody's own account: open to every role. */
#[Title('Your account')]
class Account extends Component
{
    public string $current_password = '';

    public string $new_password = '';

    /** Confirms "Sign out other devices". */
    public string $devices_password = '';

    public function changePassword(): void
    {
        $this->validate(['current_password' => 'required', 'new_password' => ['required', Password::min(10)]]);
        $this->confirmPassword('current_password');

        $this->user()->update(['password' => $this->new_password]);
        Auth::guard()->keepThisDevice();

        $this->reset('current_password', 'new_password');
        $this->dispatch('toast', message: 'Password changed. Other devices are signed out.');
    }

    public function signOutOthers(): void
    {
        $this->validate(['devices_password' => 'required'], [], ['devices_password' => 'password']);
        $this->confirmPassword('devices_password');

        // Stores the same password with a new hash; sessions and cookies made with the old hash stop working.
        Auth::logoutOtherDevices($this->devices_password);

        $this->reset('devices_password');
        $this->dispatch('toast', message: 'Other devices are signed out');
    }

    /** Somebody at an unlocked screen must not be able to guess it here. */
    private function confirmPassword(string $field): void
    {
        $tries = new Backoff('confirm-password:'.$this->user()->id, free: 5, firstPause: 30, maxPause: 900);
        if ($wait = $tries->attempt()) {
            throw ValidationException::withMessages([$field => 'Too many tries. Try again in '.Backoff::describe($wait).'.']);
        }
        if (! Hash::check($this->{$field}, $this->user()->password)) {
            throw ValidationException::withMessages([$field => 'This is not your current password.']);
        }
        $tries->clear();
    }

    private function user(): User
    {
        return Auth::user();
    }

    public function render()
    {
        return view('livewire.account', ['user' => $this->user()]);
    }
}
