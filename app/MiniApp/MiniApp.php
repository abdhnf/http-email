<?php

namespace App\MiniApp;

use App\Inbound\Telegram;
use App\Models\MailThread;
use App\Models\Setting;
use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Whether the Telegram Mini App is on, where it is, and which sign-ins belong to it. */
class MiniApp
{
    /** Session key: this sign-in came from Telegram, by this Telegram user. It opens /miniapp and nothing else. */
    private const SESSION = 'mini_app';

    /** Start of the parameter of a link to a conversation. Telegram allows letters, digits, _ and - in it. */
    private const THREAD = 't_';

    public function __construct(private readonly Telegram $telegram) {}

    public function enabled(): bool
    {
        return (bool) Setting::get('mini_app_enabled');
    }

    /** On, and the bot is the one whose name was read. */
    public function available(): bool
    {
        return $this->enabled() && $this->botUsername() !== null;
    }

    public function botId(): string
    {
        return $this->telegram->botId();
    }

    /** Null until readBot() found out, also after the token of a different bot was saved. */
    public function botUsername(): ?string
    {
        $bot = Setting::get('mini_app_bot');

        return is_array($bot) && $this->botId() !== '' && $bot['id'] === $this->botId() ? $bot['username'] : null;
    }

    /** False when the bot has no Main Mini App at @BotFather yet, which links need. Null when unknown. */
    public function registered(): ?bool
    {
        return $this->botUsername() === null ? null : (bool) (Setting::get('mini_app_bot')['main'] ?? false);
    }

    /** Ask Telegram who the bot is. @return string|null the problem, or null when it worked */
    public function readBot(): ?string
    {
        if (! $this->telegram->configured()) {
            return 'Save a Telegram bot token under Inbox first.';
        }

        $reply = $this->telegram->me();
        $username = $reply->result['username'] ?? null;
        if (! $reply->ok || ! is_string($username)) {
            return $reply->problem();
        }
        Setting::put('mini_app_bot', ['id' => $this->botId(), 'username' => $username, 'main' => (bool) ($reply->result['has_main_web_app'] ?? false)]);

        return null;
    }

    /** From APP_URL, like the address registered at @BotFather. */
    public static function url(string $path = '/miniapp'): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }

    /** Opens the Mini App in Telegram, which passes $start on inside the signed data. */
    public function link(string $start = ''): string
    {
        return "https://t.me/{$this->botUsername()}?startapp".($start === '' ? '' : "={$start}");
    }

    /** Opens one conversation there, see home(). Null while such links would not work. */
    public function threadLink(MailThread $thread): ?string
    {
        return $this->available() && $this->registered() ? $this->link(self::THREAD.$thread->uuid) : null;
    }

    /** People who read mail, and people who only decide who may. */
    public static function isFor(User $user): bool
    {
        return $user->can('view_inbox') || $user->can('manage_mailboxes');
    }

    /** Where a launch ends. Says nothing about rights: the page decides, the same way for a conversation that does not exist. */
    public static function home(User $user, ?string $startParam = null): string
    {
        if (! $user->can('view_inbox')) {
            return route('mini.mailboxes');
        }
        $thread = Str::after((string) $startParam, self::THREAD);

        return str_starts_with((string) $startParam, self::THREAD) && Str::isUuid($thread) ? route('mini.thread', $thread) : route('mini.inbox');
    }

    /** The connection, if it was made with the bot that is in use now. */
    public function accountOf(int $telegramUserId): ?TelegramAccount
    {
        return TelegramAccount::with('user')->where('telegram_user_id', $telegramUserId)->where('bot_id', $this->botId())->first();
    }

    public static function markSession(?int $telegramUserId): void
    {
        $telegramUserId === null ? session()->forget(self::SESSION) : session()->put(self::SESSION, $telegramUserId);
    }

    public static function sessionIsOurs(): bool
    {
        return Auth::check() && self::sessionUser() !== null;
    }

    /** The Telegram user who signed in. */
    public static function sessionUser(): ?int
    {
        return session(self::SESSION);
    }

    /** Asked on every request, so that turning it off or disconnecting ends open Mini Apps at once. */
    public function admits(?User $user, ?int $telegramUserId = null): bool
    {
        $signedInAs = self::sessionUser();

        return $user && $signedInAs && $this->available()
            && ($telegramUserId === null || $telegramUserId === $signedInAs)
            && self::isFor($user) && ! $user->mustSetUpTwoFactor()
            && $this->accountOf($signedInAs)?->user_id === $user->id;
    }

    /** Where a request comes from, to send it back to the right page. Says nothing about rights. */
    public static function isRequest(Request $request): bool
    {
        return $request->is('miniapp', 'miniapp/*')
            || ($request->hasHeader('X-Livewire') && str_starts_with((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH), '/miniapp'));
    }
}
