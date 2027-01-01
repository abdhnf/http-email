<?php

namespace App\MiniApp;

use App\Models\Setting;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Services\EmailIntake;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Pairs a user with a Telegram account: a code from Your account that comes back inside Telegram's signed data. */
class AccountLinks
{
    public const MINUTES = 10;

    private const PREFIX = 'link_';

    public function __construct(private readonly MiniApp $miniApp, private readonly TrustedDevices $devices, private readonly EmailIntake $intake) {}

    /** @return string for MiniApp::link(). A new code replaces the one before. */
    public function start(User $user): string
    {
        $code = Str::random(43);
        Cache::put($this->key($user->id), hash('sha256', $code), now()->addMinutes(self::MINUTES));

        return self::PREFIX."{$user->id}_{$code}";
    }

    public static function isLink(?string $startParam): bool
    {
        return str_starts_with((string) $startParam, self::PREFIX);
    }

    /** Whose account this code connects; null when it was used, replaced or is too old. */
    public function userFor(?string $startParam): ?User
    {
        if (! preg_match('/\A'.self::PREFIX.'(\d{1,18})_(\w{43})\z/', (string) $startParam, $match)) {
            return null;
        }
        $expected = Cache::get($this->key((int) $match[1]));

        return is_string($expected) && hash_equals($expected, hash('sha256', $match[2]))
            ? User::where('is_active', true)->find((int) $match[1])
            : null;
    }

    /**
     * Use the code up and save the pair.
     *
     * @param  array{id: int, name: string, username: ?string}  $telegram
     * @return User|null null when the code no longer works or the Telegram account belongs to somebody else
     */
    public function connect(string $startParam, array $telegram): ?User
    {
        try {
            $user = DB::transaction(function () use ($startParam, $telegram) {
                // The lock lets one of two requests with the same code through.
                $user = $this->userFor($startParam);
                if (! $user || ! User::whereKey($user->id)->lockForUpdate()->first() || ! $this->userFor($startParam)) {
                    return null;
                }
                if ($this->takenByAnother($telegram['id'], $user)) {
                    return null;
                }

                $this->forget($user);
                TelegramAccount::create([
                    'user_id' => $user->id, 'telegram_user_id' => $telegram['id'], 'bot_id' => $this->miniApp->botId(),
                    'name' => $telegram['name'], 'username' => $telegram['username'],
                ]);
                Cache::forget($this->key($user->id));

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($user) {
            $this->tell($user, $telegram);
        }

        return $user;
    }

    /** Also removes a pair from an earlier bot, which no longer opens anything. */
    public function takenByAnother(int $telegramUserId, User $user): bool
    {
        TelegramAccount::where('telegram_user_id', $telegramUserId)->where('bot_id', '!=', $this->miniApp->botId())->delete();

        return TelegramAccount::where('telegram_user_id', $telegramUserId)->where('user_id', '!=', $user->id)->exists();
    }

    public function disconnect(User $user): void
    {
        $this->forget($user);
        Cache::forget($this->key($user->id));
    }

    private function forget(User $user): void
    {
        TelegramAccount::where('user_id', $user->id)->delete();
        $this->devices->forget($user);
    }

    /** In case it was not the user. Mail that cannot be sent must not undo the connection. */
    private function tell(User $user, array $telegram): void
    {
        $from = Setting::get('default_from');
        if (! $from) {
            return;
        }

        $who = $telegram['name'].($telegram['username'] ? " (@{$telegram['username']})" : '');
        try {
            $this->intake->create($this->intake->normalize([
                'from' => $from,
                'to' => [$user->email],
                'subject' => 'A Telegram account was connected to your mailroute account',
                'text' => "Hello {$user->name},\n\nThe Telegram account {$who} can now read your mail in mailroute.\n\n"
                    ."If this was not you, disconnect it under Your account and change your password:\n".MiniApp::url('/dashboard/account')."\n",
            ]));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function key(int $userId): string
    {
        return "mini-app-link:{$userId}";
    }
}
