<?php

namespace App\Auth;

use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Laravel's session guard with an end to every sign-in, counted from the sign-in itself and checked here:
 * a page with wire:poll never becomes idle, and the lifetime of a cookie is only a request to the browser.
 */
class DashboardGuard extends SessionGuard
{
    /** Without "Keep me signed in". With it, `remember` in config/auth.php counts. */
    public const SESSION_HOURS = 12;

    private const UNTIL = 'signed_in_until';

    public function login(Authenticatable $user, $remember = false)
    {
        $this->session->put(self::UNTIL, now()->addHours(self::SESSION_HOURS)->timestamp);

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
            && (int) $this->session->get(self::UNTIL) <= now()->timestamp;
    }

    /** The user changed their password on this device: it stays signed in, all others do not. */
    public function keepThisDevice(): void
    {
        $this->user?->refresh();
        if ($this->user && $this->recaller()) {
            $this->queueRecallerCookie($this->user);
        }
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
        $until = (int) ($recaller->segments()[3] ?? 0) + $this->getRememberDuration() * 60;

        if (! $user || $until <= now()->timestamp) {
            $this->viaRemember = false;

            return null;
        }
        $this->session->put(self::UNTIL, $until);

        return $user;
    }
}
