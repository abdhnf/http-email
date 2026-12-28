<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** What happens after the first step, a password or Google, was right: the second step if the user has one, then the sign-in. */
class SignIn
{
    /** Session key for a sign-in that still needs its second step. */
    private const PENDING = 'second_step';

    private const PENDING_MINUTES = 10;

    /** @return bool false when a code is needed first */
    public function firstStepDone(User $user, bool $remember): bool
    {
        if (! $user->hasTwoFactor()) {
            $this->finish($user, $remember);

            return true;
        }

        // Nobody is signed in yet: the session only notes who passed the first step.
        session()->put(self::PENDING, [
            'user' => $user->id,
            'password' => hash('sha256', $user->password),
            'remember' => $remember,
            'until' => now()->addMinutes(self::PENDING_MINUTES)->timestamp,
        ]);

        return false;
    }

    /** Only after TwoFactor::check(). */
    public function secondStepDone(User $user): void
    {
        $this->finish($user, session()->pull(self::PENDING)['remember']);
    }

    /** Who passed the first step in this session. A changed password makes them start again. */
    public function pendingUser(): ?User
    {
        $pending = session(self::PENDING);
        if (! $pending || $pending['until'] <= now()->timestamp) {
            return null;
        }
        $user = User::where('is_active', true)->find($pending['user']);

        return $user && $user->hasTwoFactor() && hash_equals($pending['password'], hash('sha256', $user->password)) ? $user : null;
    }

    public function forget(): void
    {
        session()->forget(self::PENDING);
    }

    private function finish(User $user, bool $remember): void
    {
        Auth::login($user, $remember);
        KnownDevice::remember($user->email);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
