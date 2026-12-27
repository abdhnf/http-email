<?php

namespace App\Auth;

use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Remembers in an (encrypted) cookie that somebody signed in from this browser before. It opens nothing; it only
 * gives the browser its own count of failed tries, so an attack on the account from elsewhere does not slow it down.
 */
final class KnownDevice
{
    public const COOKIE = 'mailroute_device';

    private const DAYS = 180;

    /** The name to count failed tries under: this browser if the account signed in here before, or else the account. */
    public static function bucket(string $email): string
    {
        [$account, $device] = explode('|', (string) request()->cookie(self::COOKIE)) + [1 => ''];
        $hash = self::hash($email);

        return $device !== '' && hash_equals($hash, $account) ? "device:{$device}" : "account:{$hash}";
    }

    public static function remember(string $email): void
    {
        $bucket = self::bucket($email);
        $device = str_starts_with($bucket, 'device:') ? substr($bucket, 7) : Str::random(32);
        Cookie::queue(self::COOKIE, self::hash($email).'|'.$device, self::DAYS * 24 * 60);
    }

    private static function hash(string $email): string
    {
        return hash('sha256', Str::lower($email));
    }
}
