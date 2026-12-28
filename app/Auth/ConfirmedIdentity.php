<?php

namespace App\Auth;

use App\Models\User;

/** Notes in the session that the user just proved again who they are, which the account page asks for. */
final class ConfirmedIdentity
{
    public const MINUTES = 15;

    private const KEY = 'identity_confirmed';

    public static function remember(User $user): void
    {
        session()->put(self::KEY, ['user' => $user->id, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);
    }

    public static function holds(?User $user): bool
    {
        $confirmed = session(self::KEY);

        return $user && $confirmed && $confirmed['user'] === $user->id && $confirmed['until'] > now()->timestamp;
    }
}
