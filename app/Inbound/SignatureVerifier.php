<?php

namespace App\Inbound;

/**
 * Signature shared with workers/inbound:
 * hex(HMAC-SHA256(secret, METHOD "\n" PATH "\n" timestamp "\n" envelope)).
 * The envelope carries the size and MD5 of the body, so the body is covered too.
 */
final class SignatureVerifier
{
    public const MAX_AGE_SECONDS = 300;

    public static function sign(string $secret, string $method, string $path, string $timestamp, string $envelope = ''): string
    {
        return hash_hmac('sha256', implode("\n", [strtoupper($method), $path, $timestamp, $envelope]), $secret);
    }

    /**
     * The secrets of the Worker that sends no ID. Without a current one it is off, whatever the previous one is.
     *
     * @return array{current?: string, previous?: string}
     */
    public static function builtInSecrets(): array
    {
        $current = trim((string) config('mailroute.inbound_secret'));
        $previous = trim((string) config('mailroute.inbound_secret_previous'));

        return $current === '' ? [] : array_filter(['current' => $current, 'previous' => $previous], fn ($s) => $s !== '');
    }

    /**
     * @param  array<string, string>  $secrets
     * @return ?string the key of the secret that made the signature, null when none did
     */
    public static function match(array $secrets, string $method, string $path, string $timestamp, string $envelope, string $signature): ?string
    {
        if (! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return null;
        }

        foreach ($secrets as $key => $secret) {
            // An empty secret never counts as a match.
            if ($secret !== '' && hash_equals(self::sign($secret, $method, $path, $timestamp, $envelope), strtolower($signature))) {
                return $key;
            }
        }

        return null;
    }
}
