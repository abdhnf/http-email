<?php

namespace App\Livewire;

use App\Auth\Captcha;
use App\Auth\SignInMethods;
use App\Inbound\Telegram;
use App\MiniApp\MiniApp;
use App\Models\Setting;
use App\Models\User;
use App\Rules\TelegramChatId;
use App\Support\QueueWorkers;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Settings')]
class Settings extends Component
{
    private const TELEGRAM_MESSAGES = ['telegram_bot_token.regex' => 'A bot token looks like 123456:ABC-DEF. Copy it from @BotFather.'];

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_settings');
    }

    public ?string $default_from = '';

    public int $retention_days = 30;

    public int $breaker_threshold = 3;

    public int $breaker_cooldown_seconds = 300;

    /** "auto" follows the CPU cores; "manual" runs queue_workers_manual workers. */
    public string $queue_mode = 'auto';

    public int $queue_workers_manual = 2;

    public string $captcha_mode = 'off';

    public string $captcha_site_key = '';

    /** Only filled when the admin types a new secret; the stored one never reaches the browser. */
    public string $captcha_secret = '';

    public float $captcha_min_score = 0.5;

    public bool $password_login = true;

    public bool $google_login = false;

    public string $google_client_id = '';

    /** Only filled when the owner types a new secret; the stored one never reaches the browser. */
    public string $google_client_secret = '';

    /** Every owner needs two-step verification. */
    public bool $require_owner_two_factor = false;

    /** Broadcast defaults: queue window per campaign, a global per-minute ceiling, compliance line. */
    public int $broadcast_window = 300;

    public ?string $broadcast_per_minute = '';

    public ?string $broadcast_footer = '';

    /** Delete unsubscribed contacts older than this many days; empty keeps them forever. */
    public ?int $contact_retention_days = null;

    /** Days to keep received mail; empty keeps it forever. */
    public ?int $inbound_retention_days = null;

    /** Only filled when the admin types a new token; the stored one never reaches the browser. */
    public string $telegram_bot_token = '';

    /** Chat for messages about receiving itself; empty turns them off. */
    public string $alert_telegram_chat_id = '';

    /** The Telegram Mini App, for owners. */
    public bool $mini_app_enabled = false;

    /** Outcome of the last test message. @var array{ok: bool, text: string}|null */
    #[Locked]
    public ?array $alertTest = null;

    public function mount(Captcha $captcha, SignInMethods $methods): void
    {
        foreach (array_keys(Setting::DEFAULTS) as $key) {
            $this->{$key} = Setting::get($key) ?? $this->{$key};
        }

        $this->inbound_retention_days = Setting::get('inbound_retention_days');
        $this->alert_telegram_chat_id = (string) Setting::get('alert_telegram_chat_id');
        $this->queue_mode = QueueWorkers::mode();
        $this->queue_workers_manual = QueueWorkers::manual() ?? QueueWorkers::auto();

        $this->require_owner_two_factor = (bool) Setting::get('require_owner_two_factor');
        if (auth()->user()->isOwner()) {
            $this->mini_app_enabled = app(MiniApp::class)->enabled();
            $this->password_login = $methods->password();
            $this->google_login = $methods->google();
            $this->google_client_id = $methods->googleClientId();
        }
        $this->captcha_mode = $captcha->mode();
        $this->captcha_site_key = $captcha->siteKey();
        $this->captcha_min_score = $captcha->minScore();
    }

    public function save(Captcha $captcha): void
    {
        $data = $this->validate([
            'default_from' => ['nullable', 'string', 'max:320'],
            'retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'breaker_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'breaker_cooldown_seconds' => ['required', 'integer', 'min:10', 'max:86400'],
            'queue_mode' => ['required', Rule::in(['auto', 'manual'])],
            'queue_workers_manual' => [$this->queue_mode === 'manual' ? 'required' : 'nullable', 'integer', 'min:1', 'max:'.QueueWorkers::HARD_MAX],
        ], [], ['queue_workers_manual' => 'number of workers']);

        $workers = $data['queue_mode'] === 'manual' ? (int) $data['queue_workers_manual'] : 'auto';
        unset($data['queue_mode'], $data['queue_workers_manual']);

        foreach ($data as $key => $value) {
            Setting::put($key, $value === '' ? null : $value);
        }
        Setting::put('queue_workers', $workers);

        $this->dispatch('toast', message: 'Settings saved');
    }

    public function saveCaptcha(Captcha $captcha): void
    {
        $enabling = $this->captcha_mode !== 'off';
        $needsSecret = $enabling && ! $captcha->hasSecret();

        $this->validate([
            'captcha_mode' => ['required', Rule::in(array_keys(Captcha::MODES))],
            'captcha_site_key' => [$enabling ? 'required' : 'nullable', 'string', 'max:100'],
            'captcha_secret' => [$needsSecret ? 'required' : 'nullable', 'string', 'max:100'],
            'captcha_min_score' => ['required', 'numeric', 'min:0.1', 'max:0.9'],
        ], [], [
            'captcha_site_key' => 'site key',
            'captcha_secret' => 'secret key',
            'captcha_min_score' => 'minimum score',
        ]);

        Setting::put('captcha_mode', $this->captcha_mode);
        Setting::put('captcha_site_key', trim($this->captcha_site_key) ?: null);
        Setting::put('captcha_min_score', round($this->captcha_min_score, 1));
        if (trim($this->captcha_secret) !== '') {
            Captcha::storeSecret(trim($this->captcha_secret));
        }

        $this->captcha_secret = '';
        $this->dispatch('toast', message: $enabling
            ? Captcha::MODES[$this->captcha_mode].' enabled on the sign-in page'
            : 'Sign-in captcha turned off');
    }

    public function saveSignIn(SignInMethods $methods): void
    {
        abort_unless(auth()->user()->isOwner(), 403);
        $this->google_client_id = trim($this->google_client_id);
        $this->google_client_secret = trim($this->google_client_secret);
        $this->validate([
            'password_login' => 'boolean',
            'google_login' => 'boolean',
            'google_client_id' => [$this->google_login ? 'required' : 'nullable', 'string', 'max:200', 'regex:/\A[\w.-]+\.apps\.googleusercontent\.com\z/'],
            'google_client_secret' => [$this->google_login && ! $methods->hasGoogleSecret() ? 'required' : 'nullable', 'string', 'max:200'],
        ], ['google_client_id.regex' => 'A client ID ends with .apps.googleusercontent.com.'], [
            'google_client_id' => 'client ID',
            'google_client_secret' => 'client secret',
        ]);

        // Nobody must end up in front of a sign-in page that cannot let them in.
        $newKeys = $this->google_client_id !== $methods->googleClientId() || $this->google_client_secret !== '';
        if ($problem = match (true) {
            $this->password_login => null,
            ! $this->google_login => 'Keep at least one way to sign in.',
            $newKeys => 'New Google keys have to work before you can turn this off. Save them with this on, then connect Google under Your account.',
            ! $methods->googleWorks() || auth()->user()->google_id === null => 'First connect Google under Your account. That proves the keys work and that you can still get in.',
            default => null,
        }) {
            throw ValidationException::withMessages(['password_login' => $problem]);
        }

        if ($this->google_client_secret !== '') {
            SignInMethods::storeGoogleSecret($this->google_client_secret);
        }
        Setting::put('google_client_id', $this->google_client_id ?: null);
        Setting::put('google_login', $this->google_login);
        Setting::put('password_login', $this->password_login);

        $this->google_client_secret = '';
        $this->dispatch('toast', message: 'Sign-in methods saved');
    }

    public function forgetGoogleKeys(): void
    {
        abort_unless(auth()->user()->isOwner(), 403);
        Setting::put('password_login', true);
        Setting::put('google_login', false);
        Setting::put('google_client_id', null);
        SignInMethods::storeGoogleSecret(null);
        $this->reset('password_login', 'google_login', 'google_client_id', 'google_client_secret');
        $this->resetErrorBag();
        $this->dispatch('toast', message: 'Google keys removed. Everybody signs in with a password.');
    }

    public function saveTwoFactor()
    {
        abort_unless(auth()->user()->isOwner(), 403);
        $this->validate(['require_owner_two_factor' => 'boolean']);
        Setting::put('require_owner_two_factor', $this->require_owner_two_factor);

        // Turning it on applies to you as well.
        if (auth()->user()->mustSetUpTwoFactor()) {
            return $this->redirectRoute('account', navigate: true);
        }
        $this->dispatch('toast', message: $this->require_owner_two_factor ? 'Owners now need two-step verification' : 'Two-step verification is optional for owners');
    }

    public function saveBroadcast(): void
    {
        $data = $this->validate([
            'broadcast_window' => ['required', 'integer', 'min:1', 'max:5000'],
            'broadcast_per_minute' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'broadcast_footer' => ['nullable', 'string', 'max:500'],
            'contact_retention_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ], [], [
            'broadcast_window' => 'queue window',
            'broadcast_per_minute' => 'per-minute limit',
            'broadcast_footer' => 'footer line',
            'contact_retention_days' => 'contact retention',
        ]);

        Setting::put('broadcast_window', (int) $data['broadcast_window']);
        Setting::put('broadcast_per_minute', $data['broadcast_per_minute'] === null ? null : (int) $data['broadcast_per_minute']);
        Setting::put('broadcast_footer', trim((string) $data['broadcast_footer']) ?: null);
        Setting::put('contact_retention_days', $data['contact_retention_days'] === null ? null : (int) $data['contact_retention_days']);

        $this->broadcast_per_minute = $data['broadcast_per_minute'] === null ? '' : (string) (int) $data['broadcast_per_minute'];

        $this->dispatch('toast', message: 'Broadcast settings saved');
    }

    public function saveMiniApp(MiniApp $miniApp): void
    {
        abort_unless(auth()->user()->isOwner(), 403);
        $this->validate(['mini_app_enabled' => 'boolean']);

        // Also when it was on already: this is how somebody checks again after a change at @BotFather.
        if ($this->mini_app_enabled && $problem = $miniApp->readBot()) {
            throw ValidationException::withMessages(['mini_app_enabled' => $problem]);
        }
        Setting::put('mini_app_enabled', $this->mini_app_enabled);
        $this->dispatch('toast', message: $this->mini_app_enabled ? 'The Mini App is on' : 'The Mini App is off');
    }

    public function saveInbox(MiniApp $miniApp): void
    {
        $this->alertTest = null;
        $data = $this->validate([
            'inbound_retention_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'telegram_bot_token' => $this->tokenRules(),
            'alert_telegram_chat_id' => ['nullable', 'string', 'max:64', new TelegramChatId($this->typedBot()->botId())],
        ], self::TELEGRAM_MESSAGES, [
            'inbound_retention_days' => 'retention',
            'alert_telegram_chat_id' => 'chat ID',
        ]);

        Setting::put('inbound_retention_days', $data['inbound_retention_days'] === null ? null : (int) $data['inbound_retention_days']);
        Setting::put('alert_telegram_chat_id', trim($this->alert_telegram_chat_id) ?: null);
        if (trim($this->telegram_bot_token) !== '') {
            Telegram::storeToken(trim($this->telegram_bot_token));
            if ($miniApp->enabled()) {
                $miniApp->readBot(); // a failure shows at the Mini App, which stays closed until it is solved
            }
        }

        $this->telegram_bot_token = '';
        $this->dispatch('toast', message: 'Inbox settings saved');
    }

    /** Tries what is in the form, saved or not. */
    public function testAlertChat(): void
    {
        $this->alertTest = null;
        $bot = $this->typedBot();
        $this->validate([
            'telegram_bot_token' => $this->tokenRules(),
            'alert_telegram_chat_id' => ['required', 'string', 'max:64', new TelegramChatId($bot->botId())],
        ], self::TELEGRAM_MESSAGES, ['alert_telegram_chat_id' => 'chat ID']);

        if (! $bot->configured()) {
            $this->addError('telegram_bot_token', 'Enter the bot token first.');

            return;
        }

        $reply = $bot->message(trim($this->alert_telegram_chat_id), "<b>Test message</b>\nSystem alerts from mailroute arrive here.");
        $this->alertTest = ['ok' => $reply->ok, 'text' => $reply->ok ? 'Test message sent. Check the chat in Telegram.' : $reply->problem()];
    }

    /** @return list<string> */
    private function tokenRules(): array
    {
        return ['nullable', 'string', 'max:200', 'regex:/\A\s*\d+:[\w-]+\s*\z/'];
    }

    /** The bot of the token in the form, or else the saved one. */
    private function typedBot(): Telegram
    {
        return new Telegram(trim($this->telegram_bot_token) ?: null);
    }

    public function forgetTelegramToken(): void
    {
        Telegram::storeToken(null);
        $this->dispatch('toast', message: 'Bot token removed. Notifications are off.');
    }

    public function forgetCaptchaSecret(): void
    {
        Captcha::storeSecret(null);
        Setting::put('captcha_mode', 'off');
        $this->captcha_mode = 'off';
        $this->dispatch('toast', message: 'Secret key removed and captcha turned off');
    }

    public function render(Captcha $captcha, Telegram $telegram, SignInMethods $methods)
    {
        return view('livewire.settings', [
            'isOwner' => auth()->user()->isOwner(),
            'ownersWithout' => User::whereNull('two_factor_confirmed_at')->where('is_active', true)->whereRelation('role', 'is_owner', true)->orderBy('name')->pluck('name'),
            'passwordActive' => $methods->password(),
            'googleActive' => $methods->google(),
            'hasGoogleSecret' => $methods->hasGoogleSecret(),
            'googleCallback' => SignInMethods::googleCallbackUrl(),
            'activeUsers' => User::where('is_active', true)->count(),
            'googleUsers' => User::where('is_active', true)->whereNotNull('google_id')->count(),
            'miniApp' => app(MiniApp::class),
            'miniAppUrl' => MiniApp::url(),
            'hasTelegramToken' => $telegram->configured(),
            'hasSecret' => $captcha->hasSecret(),
            'captchaActive' => $captcha->enabled(),
            'killSwitch' => (bool) config('mailroute.captcha_disabled'),
            'workers' => [
                'cores' => QueueWorkers::cores(),
                'auto' => QueueWorkers::auto(),
                'max' => QueueWorkers::maxAuto(),
                'limit' => QueueWorkers::HARD_MAX,
                'running' => QueueWorkers::desired(),
                'viaScheduler' => (bool) config('mailroute.queue_via_scheduler'),
            ],
        ]);
    }
}
