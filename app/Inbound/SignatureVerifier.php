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

    /** Receiving is off without a secret; an empty one never counts as a match. */
    public function configured(): bool
    {
        return $this->secrets() !== [];
    }

    public function verify(string $method, string $path, string $timestamp, string $envelope, string $signature): bool
    {
        if (! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        foreach ($this->secrets() as $secret) {
            if (hash_equals(self::sign($secret, $method, $path, $timestamp, $envelope), strtolower($signature))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function secrets(): array
    {
        $current = trim((string) config('mailroute.inbound_secret'));
        $previous = trim((string) config('mailroute.inbound_secret_previous'));

        return $current === '' ? [] : array_values(array_filter([$current, $previous], fn ($s) => $s !== ''));
    }
}
