<?php

namespace App\Livewire;

use App\Auth\Backoff;
use App\Auth\SignInMethods;
use App\Auth\TwoFactor;
use App\Http\Controllers\GoogleLoginController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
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

    /** Confirms "Connect Google". */
    public string $google_password = '';

    /** For setting up, turning off and new recovery codes. */
    public string $two_factor_password = '';

    public string $code = '';

    /** A new secret is on screen, waiting for the first code. */
    #[Locked]
    public bool $settingUp = false;

    /** Shown once. @var list<string> */
    #[Locked]
    public array $recoveryCodes = [];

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

    /** Asks for the password: whoever connects a Google account can open this one from then on. */
    public function connectGoogle(SignInMethods $methods)
    {
        abort_unless($methods->google(), 403);
        $this->validate(['google_password' => 'required'], [], ['google_password' => 'password']);
        $this->confirmPassword('google_password');
        $this->reset('google_password');

        return $this->redirect(GoogleLoginController::start($methods, connect: $this->user()));
    }

    public function disconnectGoogle(SignInMethods $methods): void
    {
        abort_unless($methods->password(), 403);
        $this->user()->forceFill(['google_id' => null, 'google_email' => null])->save();
        $this->dispatch('toast', message: 'Google is disconnected');
    }

    public function startTwoFactor(TwoFactor $twoFactor): void
    {
        $this->validate(['two_factor_password' => 'required'], [], ['two_factor_password' => 'password']);
        $this->confirmPassword('two_factor_password');

        $twoFactor->start($this->user());
        $this->reset('two_factor_password', 'code');
        $this->settingUp = true;
    }

    public function confirmTwoFactor(TwoFactor $twoFactor): void
    {
        abort_unless($this->settingUp, 403);
        $this->validate(['code' => 'required|string|max:64']);
        if (! $twoFactor->confirm($this->user(), $this->code)) {
            $this->reset('code');
            throw ValidationException::withMessages(['code' => 'This code is not right. Check that the clock of your phone is correct, then enter the newest code.']);
        }

        Auth::guard()->keepThisDevice();
        $this->recoveryCodes = $twoFactor->newRecoveryCodes($this->user());
        $this->reset('code', 'settingUp');
        $this->dispatch('toast', message: 'Two-step verification is on');
    }

    public function cancelTwoFactor(TwoFactor $twoFactor): void
    {
        if ($this->settingUp && ! $this->user()->hasTwoFactor()) {
            $twoFactor->remove($this->user());
        }
        $this->reset('code', 'settingUp');
        $this->resetErrorBag();
    }

    public function replaceRecoveryCodes(TwoFactor $twoFactor): void
    {
        $this->confirmBothSteps($twoFactor);
        $this->recoveryCodes = $twoFactor->newRecoveryCodes($this->user()->refresh());
        $this->dispatch('toast', message: 'The old recovery codes no longer work');
    }

    public function turnOffTwoFactor(TwoFactor $twoFactor): void
    {
        abort_if($this->user()->twoFactorRequired(), 403);
        $this->confirmBothSteps($twoFactor);
        $twoFactor->remove($this->user());
        $this->dispatch('toast', message: 'Two-step verification is off');
    }

    public function hideRecoveryCodes(): void
    {
        $this->reset('recoveryCodes');
    }

    private function confirmBothSteps(TwoFactor $twoFactor): void
    {
        $this->validate(['two_factor_password' => 'required', 'code' => 'required|string|max:64'], [], ['two_factor_password' => 'password']);
        $this->confirmPassword('two_factor_password');
        $code = $this->code;
        $this->reset('code');
        $twoFactor->check($this->user(), $code, 'code');
        $this->reset('two_factor_password');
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

    public function render(TwoFactor $twoFactor, SignInMethods $methods)
    {
        $user = $this->user();

        return view('livewire.account', [
            'user' => $user,
            'googleLogin' => $methods->google(),
            'passwordLogin' => $methods->password(),
            'qrCode' => $this->settingUp ? $twoFactor->qrCode($user) : null,
        ]);
    }
}
