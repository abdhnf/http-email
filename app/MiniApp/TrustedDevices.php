<?php

namespace App\MiniApp;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Phones where a two-step code was entered. The token stays in Telegram's encrypted storage; here is only its hash. */
class TrustedDevices
{
    public const DAYS = 30;

    public function remember(User $user): string
    {
        $token = Str::random(64);
        DB::table('telegram_devices')->where('expires_at', '<=', now())->delete();
        DB::table('telegram_devices')->insert([
            'user_id' => $user->id, 'token_hash' => hash('sha256', $token),
            'created_at' => now(), 'expires_at' => now()->addDays(self::DAYS),
        ]);

        return $token;
    }

    public function knows(User $user, ?string $token): bool
    {
        return $token !== null && DB::table('telegram_devices')
            ->where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            // Two-step verification was set up anew since: that code was for an older secret.
            ->where('created_at', '>=', $user->two_factor_confirmed_at)
            ->exists();
    }

    public function forget(User $user): void
    {
        DB::table('telegram_devices')->where('user_id', $user->id)->delete();
    }
}
