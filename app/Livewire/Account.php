<?php

namespace App\Livewire;

use App\Auth\SignInMethods;
use App\Auth\TwoFactor;
use App\Http\Controllers\GoogleLoginController;
use App\MiniApp\AccountLinks;
use App\MiniApp\MiniApp;
use App\MiniApp\TrustedDevices;
use App\Models\User;
use App\Support\QrCode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Everybody's own account: open to every role, after EnsureIdentityIsConfirmed. */
#[Title('Your account')]
class Account extends Component
{
    public string $new_password = '';

    public string $code = '';

    /** A new secret is on screen, waiting for the first code. */
    #[Locked]
    public bool $settingUp = false;

    /** Shown once. @var list<string> */
    #[Locked]
    public array $recoveryCodes = [];

    /** Opens the Mini App, which asks to connect. Shown while it is valid. */
    #[Locked]
    public ?string $telegramLink = null;

    #[Locked]
    public int $telegramLinkUntil = 0;

    public function changePassword(TrustedDevices $devices): void
    {
        $this->validate(['new_password' => ['required', Password::min(10)]]);

        $this->user()->update(['password' => $this->new_password]);
        Auth::guard()->keepThisDevice();
        $devices->forget($this->user());

        $this->reset('new_password');
        $this->dispatch('toast', message: 'Password changed. Other devices are signed out.');
    }

    public function signOutOthers(TrustedDevices $devices): void
    {
        Auth::guard()->signOutOtherDevices();
        $devices->forget($this->user());
        $this->dispatch('toast', message: 'Other devices are signed out');
    }

    public function connectGoogle(SignInMethods $methods)
    {
        abort_unless($methods->google(), 403);

        return $this->redirect(GoogleLoginController::connecting($methods, $this->user()));
    }

    public function disconnectGoogle(SignInMethods $methods): void
    {
        abort_unless($methods->password(), 403);
        $this->user()->withoutGoogle()->save();
        $this->dispatch('toast', message: 'Google is disconnected');
    }

    public function connectTelegram(MiniApp $miniApp, AccountLinks $links): void
    {
        abort_unless($miniApp->available() && $this->user()->can('view_inbox'), 403);
        $this->telegramLink = $miniApp->link($links->start($this->user()));
        $this->telegramLinkUntil = now()->addMinutes(AccountLinks::MINUTES)->timestamp;
    }

    public function disconnectTelegram(AccountLinks $links): void
    {
        $links->disconnect($this->user());
        $this->reset('telegramLink', 'telegramLinkUntil');
        $this->dispatch('toast', message: 'Telegram is disconnected');
    }

    public function startTwoFactor(TwoFactor $twoFactor): void
    {
        $twoFactor->start($this->user());
        $this->reset('code');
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
        $this->useCode($twoFactor);
        $this->recoveryCodes = $twoFactor->newRecoveryCodes($this->user()->refresh());
        $this->dispatch('toast', message: 'The old recovery codes no longer work');
    }

    public function turnOffTwoFactor(TwoFactor $twoFactor): void
    {
        abort_if($this->user()->twoFactorRequired(), 403);
        $this->useCode($twoFactor);
        $twoFactor->remove($this->user());
        $this->dispatch('toast', message: 'Two-step verification is off');
    }

    public function hideRecoveryCodes(): void
    {
        $this->reset('recoveryCodes');
    }

    /** Being confirmed is not enough to weaken the second step: that takes the second step itself. */
    private function useCode(TwoFactor $twoFactor): void
    {
        $this->validate(['code' => 'required|string|max:64']);
        $code = $this->code;
        $this->reset('code');
        $twoFactor->check($this->user(), $code, 'code');
    }

    private function user(): User
    {
        return Auth::user();
    }

    public function render(TwoFactor $twoFactor, SignInMethods $methods, MiniApp $miniApp)
    {
        $user = $this->user();
        $telegram = $user->telegramAccount()->first();
        // The phone answered, or nobody did in time.
        if ($this->telegramLink !== null && ($telegram?->bot_id === $miniApp->botId() || $this->telegramLinkUntil <= now()->timestamp)) {
            $this->reset('telegramLink', 'telegramLinkUntil');
        }

        return view('livewire.account', [
            'user' => $user,
            'googleLogin' => $methods->google(),
            'passwordLogin' => $methods->password(),
            'miniApp' => $miniApp->available() && $user->can('view_inbox'),
            'telegram' => $telegram,
            'telegramWorks' => $telegram?->bot_id === $miniApp->botId(),
            'telegramQr' => $this->telegramLink === null ? null : QrCode::svg($this->telegramLink),
            'qrCode' => $this->settingUp ? $twoFactor->qrCode($user) : null,
        ]);
    }
}
