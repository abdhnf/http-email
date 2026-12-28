<?php

namespace App\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * Laravel's session guard with an end to every sign-in, counted from the sign-in itself and checked here:
 * a page with wire:poll never becomes idle, and the lifetime of a cookie is only a request to the browser.
 */
class DashboardGuard extends SessionGuard
{
    /** Without "Keep me signed in". With it, `remember` in config/auth.php counts. */
    public const SESSION_HOURS = 12;

    private const UNTIL = 'signed_in_until';

    private const SECOND_STEP = 'second_step_done';

    private const GENERATION = 'sign_in_generation';

    /** Call this only after the second step, for a user who has one. */
    public function login(Authenticatable $user, $remember = false)
    {
        $this->session->put(self::UNTIL, now()->addHours(self::SESSION_HOURS)->timestamp);
        $this->noteAccount($user);

        // A cookie left from before must not bring this sign-in back after its end.
        if (! $remember && $this->recaller()) {
            $this->getCookieJar()->queue($this->getCookieJar()->forget($this->getRecallerName()));
        }

        parent::login($user, $remember);
    }

    /** EnsureSessionIsValid asks this on every request. */
    public function sessionHasEnded(): bool
    {
        // Without an id in the session the user was set by code for this request only.
        return $this->session->has($this->getName())
            && ((int) $this->session->get(self::UNTIL) <= now()->timestamp
                || (int) $this->session->get(self::GENERATION) !== (int) $this->user()?->sign_in_generation
                // Signed in with only a password, before the second step was turned on.
                || ($this->user()?->hasTwoFactor() && ! $this->session->get(self::SECOND_STEP)));
    }

    /** The user changed their password or turned on the second step here: this device stays signed in, all others do not. */
    public function keepThisDevice(): void
    {
        if (! $this->user) {
            return;
        }
        $this->noteAccount($this->user->refresh());
        if ($this->recaller()) {
            $this->queueRecallerCookie($this->user);
        }
    }

    /** Unlike Laravel's logoutOtherDevices(), this needs no password: users may only have Google. */
    public function signOutOtherDevices(): void
    {
        $this->user->forceFill([
            'sign_in_generation' => (int) $this->user->sign_in_generation + 1, // ends open sessions
            'remember_token' => Str::random(60), // and "Keep me signed in" cookies
        ])->save();
        $this->keepThisDevice();
    }

    private function noteAccount(Authenticatable $user): void
    {
        $this->session->put(self::SECOND_STEP, $user->hasTwoFactor());
        $this->session->put(self::GENERATION, (int) $user->sign_in_generation);
    }

    protected function queueRecallerCookie(Authenticatable $user)
    {
        parent::queueRecallerCookie($user);
        $this->session->put(self::UNTIL, now()->addMinutes($this->getRememberDuration())->timestamp);
    }

    /** Adds when the cookie was issued. Cookies are encrypted, so the browser cannot change it. */
    protected function createRecaller($value)
    {
        return parent::createRecaller($value.'|'.now()->timestamp);
    }

    protected function userFromRecaller($recaller)
    {
        $user = parent::userFromRecaller($recaller);
        $issued = (int) ($recaller->segments()[3] ?? 0);
        $until = $issued + $this->getRememberDuration() * 60;

        // A cookie from before the second step was turned on proves only the password.
        if (! $user || $until <= now()->timestamp || $issued < (int) $user->two_factor_confirmed_at?->timestamp) {
            $this->viaRemember = false;

            return null;
        }
        $this->session->put(self::UNTIL, $until);
        $this->noteAccount($user);

        return $user;
    }
}
