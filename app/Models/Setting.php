<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    public const DEFAULTS = [
        'default_from' => null,
        'retention_days' => 30,
        'breaker_threshold' => 3,
        'breaker_cooldown_seconds' => 300,
        // Broadcasts: how many emails may sit in the queue per campaign, the ceiling
        // for enqueueing per minute (null = as fast as the providers allow) and the
        // compliance line added when a template has no unsubscribe link.
        'broadcast_window' => 300,
        'broadcast_per_minute' => null,
        'broadcast_footer' => null,
    ];

    /** Inbox: days to keep received mail (null = forever). The bot token is stored encrypted. */
    public const INBOX_DEFAULTS = [
        'inbound_retention_days' => null,
        'telegram_bot_token' => null,
        // Chat for messages about receiving itself (see InboundAlerts). Null = no messages.
        'alert_telegram_chat_id' => null,
    ];

    /** Only an owner can change these. */
    public const SECURITY_DEFAULTS = [
        'require_owner_two_factor' => false,
        // The Telegram Mini App, see App\MiniApp\MiniApp. The bot is what Telegram said about it.
        'mini_app_enabled' => false,
        'mini_app_bot' => null,
        // Ways to sign in, see App\Auth\SignInMethods. The secret is stored encrypted.
        'password_login' => true,
        'google_login' => false,
        'google_client_id' => null,
        'google_client_secret' => null,
        'google_worked_with' => null,
    ];

    /** Settings with their own handling (captcha_secret is stored encrypted and never sent to the browser). */
    public const CAPTCHA_DEFAULTS = [
        'captcha_mode' => 'off',
        'captcha_site_key' => null,
        'captcha_secret' => null,
        'captcha_min_score' => 0.5,
    ];

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public static function get(string $key): mixed
    {
        $all = Cache::remember('settings.all', 60, fn () => self::pluck('value', 'key')->all());

        return $all[$key] ?? self::DEFAULTS[$key] ?? self::CAPTCHA_DEFAULTS[$key] ?? self::INBOX_DEFAULTS[$key] ?? self::SECURITY_DEFAULTS[$key] ?? null;
    }

    public static function put(string $key, mixed $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }
}
