<?php

namespace App\MiniApp;

/**
 * What Telegram tells a Mini App about the person who opened it, signed by Telegram itself.
 *
 * The signature is checked with Telegram's public key. The older `hash` is made with the bot token, so everybody
 * who knows that token could sign in as anybody; it is not accepted here.
 * https://core.telegram.org/bots/webapps#validating-data-for-third-party-use
 */
final readonly class InitData
{
    public const MAX_AGE_SECONDS = 300;

    /** A phone or server clock may be a little off. */
    private const CLOCK_SKEW_SECONDS = 60;

    private function __construct(
        public int $userId,
        public string $name,
        public ?string $username,
        public ?string $startParam,
        public int $openedAt,
        /** The same for every way to write down the same signed data. */
        public string $fingerprint,
    ) {}

    /** Telegram from before the signature existed: genuine or not, it cannot be told. */
    public static function lacksSignature(string $raw): bool
    {
        $fields = self::parse($raw);

        return isset($fields['hash']) && ! isset($fields['signature']);
    }

    /** @return self|null null when Telegram did not sign this for this bot */
    public static function verify(string $raw, string $botId): ?self
    {
        $fields = self::parse($raw);
        $signature = self::decode($fields['signature'] ?? '');
        $key = self::publicKey();
        if ($botId === '' || $signature === null || $key === null) {
            return null;
        }

        unset($fields['hash'], $fields['signature']);
        ksort($fields, SORT_STRING);
        $signed = "{$botId}:WebAppData\n".implode("\n", array_map(fn ($k, $v) => "{$k}={$v}", array_keys($fields), $fields));
        if (! sodium_crypto_sign_verify_detached($signature, $signed, $key)) {
            return null;
        }

        $user = json_decode($fields['user'] ?? '', true);
        if (! is_array($user) || ! is_int($user['id'] ?? null) || $user['id'] <= 0 || ! ctype_digit($fields['auth_date'] ?? '')) {
            return null;
        }
        $text = fn (string $field) => is_string($user[$field] ?? null) ? mb_substr(trim($user[$field]), 0, 100) : '';

        return new self(
            $user['id'],
            trim($text('first_name').' '.$text('last_name')) ?: 'Telegram user '.$user['id'],
            $text('username') ?: null,
            $fields['start_param'] ?? null,
            (int) $fields['auth_date'],
            hash('sha256', $signed),
        );
    }

    public function isFresh(): bool
    {
        $age = now()->timestamp - $this->openedAt;

        return $age <= self::MAX_AGE_SECONDS && $age >= -self::CLOCK_SKEW_SECONDS;
    }

    /** @return array<string, string> empty when a field appears twice, because readers disagree about which one counts */
    private static function parse(string $raw): array
    {
        $fields = [];
        foreach (strlen($raw) > 16384 ? [] : explode('&', $raw) as $pair) {
            [$name, $value] = array_map(urldecode(...), explode('=', $pair, 2) + [1 => '']);
            if (isset($fields[$name])) {
                return [];
            }
            $fields[$name] = $value;
        }

        return $fields;
    }

    private static function decode(string $signature): ?string
    {
        $bytes = base64_decode(strtr(rtrim($signature, '='), '-_', '+/'), true);

        return is_string($bytes) && strlen($bytes) === SODIUM_CRYPTO_SIGN_BYTES ? $bytes : null;
    }

    private static function publicKey(): ?string
    {
        $hex = (string) config('mailroute.telegram_public_key');

        return preg_match('/\A[0-9a-f]{64}\z/i', $hex) ? hex2bin($hex) : null;
    }
}
