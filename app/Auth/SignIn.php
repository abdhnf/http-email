<?php

namespace App\Auth;

use App\MiniApp\MiniApp;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** What happens after the first step, a password or Google, was right: the second step if the user has one, then the sign-in. */
class SignIn
{
    /** Session key for a sign-in that still needs its second step. */
    private const PENDING = 'second_step';

    private const PENDING_MINUTES = 10;

    /**
     * @param  int|null  $telegram  the Telegram user, when this is a sign-in to the Mini App
     * @param  bool  $codeKnown  the second step was done on this device before, see TrustedDevices
     * @return bool false when a code is needed first
     */
    public function firstStepDone(User $user, bool $remember, ?int $telegram = null, bool $codeKnown = false): bool
    {
        if (! $user->hasTwoFactor() || $codeKnown) {
            $this->finish($user, $remember, $telegram);

            return true;
        }

        // Nobody is signed in yet: the session only notes who passed the first step.
        session()->put(self::PENDING, [
            'user' => $user->id,
            'password' => hash('sha256', $user->password),
            'remember' => $remember,
            'telegram' => $telegram,
            'until' => now()->addMinutes(self::PENDING_MINUTES)->timestamp,
        ]);

        return false;
    }

    /** Only after TwoFactor::check(). */
    public function secondStepDone(User $user): void
    {
        $pending = session()->pull(self::PENDING);
        $this->finish($user, $pending['remember'], $pending['telegram'] ?? null);
    }

    /**
     * Who passed the first step in this session. A changed password makes them start again.
     * A first step in Telegram only counts for the Mini App, and one on the sign-in page only for the dashboard.
     */
    public function pendingUser(bool $miniApp = false): ?User
    {
        $pending = session(self::PENDING);
        if (! $pending || $pending['until'] <= now()->timestamp || isset($pending['telegram']) !== $miniApp) {
            return null;
        }
        $user = User::where('is_active', true)->find($pending['user']);

        return $user && $user->hasTwoFactor() && hash_equals($pending['password'], hash('sha256', $user->password)) ? $user : null;
    }

    public function forget(): void
    {
        session()->forget(self::PENDING);
    }

    private function finish(User $user, bool $remember, ?int $telegram): void
    {
        Auth::login($user, $remember);
        MiniApp::markSession($telegram);
        KnownDevice::remember($user->email);
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
    }
}
