<?php

namespace App\Auth;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/** The ways to sign in, each of which an owner can turn off, and the Google client behind one of them. */
class SignInMethods
{
    public function google(): bool
    {
        return Setting::get('google_login') && $this->googleClientId() !== '' && $this->hasGoogleSecret();
    }

    /** Always on while Google cannot be used, for example when APP_KEY changed and the secret is unreadable. */
    public function password(): bool
    {
        return Setting::get('password_login') || ! $this->google();
    }

    public function googleClientId(): string
    {
        return (string) Setting::get('google_client_id');
    }

    public function hasGoogleSecret(): bool
    {
        return $this->googleSecret() !== '';
    }

    public static function storeGoogleSecret(?string $secret): void
    {
        Setting::put('google_client_secret', $secret === null || $secret === '' ? null : Crypt::encryptString($secret));
    }

    /** Somebody came back from Google with the client that is saved now. */
    public function googleWorks(): bool
    {
        return hash_equals($this->googleFingerprint(), (string) Setting::get('google_worked_with'));
    }

    public function noteGoogleWorks(): void
    {
        if (! $this->googleWorks()) {
            Setting::put('google_worked_with', $this->googleFingerprint());
        }
    }

    /** From APP_URL, because Google only accepts the exact address that was registered there. */
    public static function googleCallbackUrl(): string
    {
        return rtrim((string) config('app.url'), '/').route('login.google', absolute: false);
    }

    /** @param array<string, string> $parameters for Google's sign-in page */
    public function googleProvider(array $parameters = []): Provider
    {
        config(['services.google' => [
            'client_id' => $this->googleClientId(),
            'client_secret' => $this->googleSecret(),
            'redirect' => self::googleCallbackUrl(),
        ]]);

        return Socialite::driver('google')->setRequest(request())->enablePKCE()->with($parameters + ['prompt' => 'select_account']);
    }

    private function googleSecret(): string
    {
        $stored = (string) Setting::get('google_client_secret');
        if ($stored === '') {
            return '';
        }

        try {
            return Crypt::decryptString($stored);
        } catch (Throwable) {
            return '';
        }
    }

    private function googleFingerprint(): string
    {
        return hash_hmac('sha256', $this->googleClientId().'|'.$this->googleSecret(), (string) config('app.key'));
    }
}
