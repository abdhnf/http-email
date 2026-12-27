<?php

namespace App\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

/** The second step of a sign-in: codes from an authenticator app (TOTP), or a recovery code. Each works once. */
class TwoFactor
{
    private const RECOVERY_CODES = 10;

    /** Without l, o, 0 and 1. 16 characters are 80 bits, enough for a fast hash. */
    private const ALPHABET = '23456789abcdefghijkmnpqrstuvwxyz';

    public function __construct(private readonly Google2FA $totp) {}

    /** A new secret that does nothing until confirm(). */
    public function start(User $user): void
    {
        abort_if($user->hasTwoFactor(), 403);
        $this->remove($user);
        $user->forceFill(['two_factor_secret' => $this->totp->generateSecretKey(32)])->save();
    }

    /** The user showed that their app has the secret. From now on every sign-in needs a code. */
    public function confirm(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $row = $this->locked($user);
            if ($row->hasTwoFactor() || ! $this->redeemTotp($row, $code)) {
                return false;
            }
            $row->forceFill(['two_factor_confirmed_at' => now()])->save();

            return true;
        });
    }

    /**
     * Use a code up, or refuse it with a validation error on $field.
     *
     * @param  string|null  $bucket  who is guessing, see KnownDevice
     *
     * @throws ValidationException
     */
    public function check(User $user, string $code, string $field, ?string $bucket = null): void
    {
        $tries = new Backoff('2fa:'.$user->id.':'.($bucket ?? 'account'), free: 5, firstPause: 30, maxPause: 900);
        if ($wait = $tries->attempt()) {
            throw ValidationException::withMessages([$field => 'Too many wrong codes. Try again in '.Backoff::describe($wait).'.']);
        }

        $valid = DB::transaction(function () use ($user, $code) {
            $row = $this->locked($user);

            return $row->hasTwoFactor() && ($this->redeemTotp($row, $code) || $this->redeemRecoveryCode($row, $code));
        });
        if (! $valid) {
            throw ValidationException::withMessages([$field => 'This code is wrong or was already used.']);
        }
        $tries->clear();
    }

    /** @return list<string> the plain codes, shown once; only hashes are stored */
    public function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => implode('-', str_split($this->random(16), 4)), range(1, self::RECOVERY_CODES));
        $user->forceFill(['two_factor_recovery_codes' => array_map($this->hash(...), $codes)])->save();

        return $codes;
    }

    public function remove(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null, 'two_factor_confirmed_at' => null,
        ])->save();
    }

    /** The link an authenticator app reads, as an SVG. */
    public function qrCode(User $user): string
    {
        $link = $this->totp->getQRCodeUrl((string) config('app.name'), $user->email, $user->two_factor_secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 2), new SvgImageBackEnd)))->writeString($link);

        return substr($svg, (int) strpos($svg, '<svg'));
    }

    private function locked(User $user): User
    {
        return User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    private function redeemTotp(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        // Unreadable after APP_KEY was changed; recovery codes still work then.
        $secret = rescue(fn () => $user->two_factor_secret, report: false);
        if (! $secret || ! preg_match('/\A\d{6}\z/', $code)) {
            return false;
        }

        // One step (30 seconds) early or late is fine, but never a step that was used before.
        $step = $this->totp->verifyKeyNewer($secret, $code, $user->two_factor_last_step, 1, intdiv(now()->timestamp, 30));
        if ($step === false) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    private function redeemRecoveryCode(User $user, string $code): bool
    {
        $codes = $user->two_factor_recovery_codes ?? [];
        $left = array_values(array_diff($codes, [$this->hash($code)]));
        if (count($left) === count($codes)) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $left])->save();

        return true;
    }

    private function hash(string $code): string
    {
        return hash('sha256', preg_replace('/[^a-z0-9]/', '', Str::lower($code)));
    }

    private function random(int $length): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, $length)));
    }
}
