<?php

namespace App\Livewire\Mini;

use App\Auth\KnownDevice;
use App\Auth\SignIn;
use App\Auth\TwoFactor;
use App\MiniApp\AccountLinks;
use App\MiniApp\InitData;
use App\MiniApp\MiniApp;
use App\MiniApp\TrustedDevices;
use App\Models\TelegramAccount;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The entrance of the Mini App: every launch passes here. It checks what Telegram signed, connects an account when
 * the launch came from a link on Your account, and signs in. Otherwise it says what is missing.
 */
#[Layout('layouts::mini')]
#[Title('Inbox')]
class Start extends Component
{
    /** Session key: the Telegram user this browser proved to be, while there is still a question to answer. */
    private const VISITOR = 'mini_app_visitor';

    private const VISITOR_MINUTES = 10;

    /** What to show; the names are explained in the view. */
    #[Locked]
    public string $screen = 'starting';

    /** From the authenticator app, or a recovery code. */
    public string $code = '';

    public function mount(MiniApp $miniApp): void
    {
        if (! $miniApp->available()) {
            $this->screen = 'off';
        }
    }

    /**
     * Called by resources/js/mini.js as soon as the page is there.
     *
     * @param  string  $initData  signed by Telegram; empty outside Telegram
     * @param  string|null  $device  from Telegram's encrypted storage, see TrustedDevices
     * @return array{go: string}|null where to go, or null when this page has something to say
     */
    public function arrive(string $initData, ?string $device, MiniApp $miniApp, AccountLinks $links): ?array
    {
        if (! $miniApp->available()) {
            return $this->show('off');
        }
        if ($initData === '') {
            return $this->show('outside');
        }
        $telegram = InitData::verify($initData, $miniApp->botId());
        if (! $telegram) {
            return $this->show(InitData::lacksSignature($initData) ? 'outdated' : 'refused');
        }

        $linking = $links->userFor($telegram->startParam);
        if (! $linking && $miniApp->admits(Auth::user(), $telegram->userId)) {
            return $this->opened($miniApp->accountOf($telegram->userId), $telegram->startParam); // reloaded, or opened again within the session
        }

        // The same launch counts once, so a copy of its data is worth nothing. A reload of this page is not a new launch.
        if ($this->visitor()['id'] !== $telegram->userId
            && (! $telegram->isFresh() || ! Cache::add("mini-app-launch:{$telegram->fingerprint}", true, InitData::MAX_AGE_SECONDS * 2))) {
            return $this->show('expired');
        }
        if (MiniApp::sessionIsOurs() && MiniApp::sessionUser() !== $telegram->userId) {
            // Two Telegram accounts on one phone share their cookies.
            Auth::guard()->logoutCurrentDevice();
            MiniApp::markSession(null);
        }

        session()->put(self::VISITOR, [
            'id' => $telegram->userId, 'name' => $telegram->name, 'username' => $telegram->username,
            'link' => $telegram->startParam, 'until' => now()->addMinutes(self::VISITOR_MINUTES)->timestamp,
        ]);

        if ($linking) {
            return $this->show($links->takenByAnother($telegram->userId, $linking) ? 'taken' : 'link');
        }
        $account = $miniApp->accountOf($telegram->userId);
        if (! $account) {
            return $this->show(AccountLinks::isLink($telegram->startParam) ? 'link-expired' : 'unconnected');
        }

        return $this->signIn($account, $device);
    }

    /** The user agreed to connect the two accounts on the screen. */
    public function connect(AccountLinks $links, MiniApp $miniApp): ?array
    {
        $visitor = $this->visitor();
        $user = $visitor['id'] === null ? null : $links->connect((string) $visitor['link'], $visitor);
        $account = $user ? $miniApp->accountOf($visitor['id']) : null;

        return $account ? $this->signIn($account, null) : $this->show('link-expired');
    }

    /** @return array{go: string, device: string}|null */
    public function verifyCode(TwoFactor $twoFactor, SignIn $signIn, TrustedDevices $devices, MiniApp $miniApp): ?array
    {
        $user = $signIn->pendingUser(miniApp: true);
        $account = $this->visitor()['id'] === null ? null : $miniApp->accountOf($this->visitor()['id']);
        if (! $user || $account?->user_id !== $user->id) {
            return $this->show('expired');
        }

        $this->validate(['code' => 'required|string|max:64']);
        $code = $this->code;
        $this->reset('code');
        $startParam = $this->visitor()['link'];
        $twoFactor->check($user, $code, 'code', KnownDevice::bucket($user->email));
        $signIn->secondStepDone($user);

        return $this->opened($account, $startParam) + ['device' => $devices->remember($user)];
    }

    private function signIn(TelegramAccount $account, ?string $device): ?array
    {
        $user = $account->user;
        if ($problem = match (true) {
            ! $user->is_active => 'inactive',
            ! MiniApp::isFor($user) => 'no-access',
            $user->mustSetUpTwoFactor() => 'two-step-missing',
            default => null,
        }) {
            return $this->show($problem);
        }

        $done = app(SignIn::class)->firstStepDone($user, remember: false, telegram: $account->telegram_user_id,
            codeKnown: $user->hasTwoFactor() && app(TrustedDevices::class)->knows($user, $device));

        return $done ? $this->opened($account, $this->visitor()['link']) : $this->show('code');
    }

    private function opened(TelegramAccount $account, ?string $startParam): array
    {
        $visitor = $this->visitor();
        $account->update(['last_used_at' => now()] + ($visitor['id'] === null ? [] : ['name' => $visitor['name'], 'username' => $visitor['username']]));
        session()->forget(self::VISITOR);

        return ['go' => MiniApp::home($account->user, $startParam)];
    }

    private function show(string $screen): null
    {
        $this->screen = $screen;

        return null;
    }

    /** @return array{id: ?int, name: ?string, username: ?string, link: ?string} */
    private function visitor(): array
    {
        $visitor = session(self::VISITOR);

        return $visitor && $visitor['until'] > now()->timestamp ? $visitor : ['id' => null, 'name' => null, 'username' => null, 'link' => null];
    }

    public function render(AccountLinks $links, MiniApp $miniApp)
    {
        $visitor = $this->visitor();
        $linking = $this->screen === 'link' ? $links->userFor($visitor['link']) : null;
        if ($this->screen === 'link' && ! $linking) {
            $this->screen = 'link-expired';
        }

        return view('livewire.mini.start', ['visitor' => $visitor, 'linking' => $linking, 'bot' => $miniApp->available() ? $miniApp->link() : null]);
    }
}
