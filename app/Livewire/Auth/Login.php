<?php

namespace App\Livewire\Auth;

use App\Auth\Backoff;
use App\Auth\Captcha;
use App\Auth\KnownDevice;
use App\Auth\SignIn;
use App\Auth\SignInMethods;
use App\Auth\TwoFactor;
use App\Http\Controllers\GoogleLoginController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::guest')]
#[Title('Sign in')]
class Login extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    /** "Keep me signed in", for signing in with a password. */
    public bool $remember = false;

    /** From the authenticator app, or a recovery code. */
    public string $code = '';

    /** Which form to show. Whether the password was right is noted in the session, not here. */
    #[Locked]
    public bool $secondStep = false;

    /** Response token from the reCAPTCHA widget (v2) or grecaptcha.execute (v3). */
    public string $captchaToken = '';

    /** First-run admin creation is allowed for this visitor. Locked so the browser cannot flip it. */
    #[Locked]
    public bool $setup = false;

    /** No user exists yet, but this visitor lacks the setup token. */
    #[Locked]
    public bool $setupLocked = false;

    public function mount(): void
    {
        if (User::count() > 0) {
            $this->secondStep = app(SignIn::class)->pendingUser() !== null;

            return;
        }

        // The first admin needs ?setup=<MAILROUTE_SETUP_TOKEN> (or php artisan app:create-admin),
        // whatever APP_ENV says, so a fresh deploy is never open to strangers. The only exception is
        // a local/testing environment reached directly from this machine, with no token configured.
        $token = (string) config('mailroute.setup_token');
        $allowed = $token !== ''
            ? hash_equals($token, (string) request()->query('setup'))
            : $this->isDirectLocalVisit();

        $this->setup = $allowed;
        $this->setupLocked = ! $allowed;
    }

    /** Local/testing environment, and the request comes straight from this machine (no proxy in between). */
    private function isDirectLocalVisit(): bool
    {
        return app()->environment(['local', 'testing'])
            && in_array(request()->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && ! request()->headers->has('X-Forwarded-For')
            && ! request()->headers->has('Forwarded');
    }

    public function login()
    {
        if ($this->setup) {
            return $this->createAdmin();
        }

        if (! app(SignInMethods::class)->password()) {
            throw ValidationException::withMessages(['email' => 'Signing in with a password is turned off.']);
        }
        $this->validate(['email' => 'required|email', 'password' => 'required']);

        // After too many wrong passwords the account+IP (and, more loosely, the IP alone)
        // is locked out for the whole lockout period, counted from the first failure.
        $maxAttempts = (int) config('mailroute.login_max_attempts');
        $lockout = (int) config('mailroute.login_lockout_minutes') * 60;
        $accountKey = 'login:'.strtolower($this->email).'|'.request()->ip();
        $ipKey = 'login-ip:'.request()->ip();

        foreach ([$accountKey => $maxAttempts, $ipKey => $maxAttempts * 4] as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
                throw ValidationException::withMessages(['email' => "Too many failed sign-in attempts. Try again in {$minutes} ".str('minute')->plural($minutes).'.']);
            }
        }

        // reCAPTCHA tokens are single use, so the widget is reset after every attempt.
        $token = $this->captchaToken;
        $this->captchaToken = '';
        if ($error = app(Captcha::class)->check($token, request()->ip())) {
            $this->dispatch('captcha-reset');
            throw ValidationException::withMessages(['captcha' => $error]);
        }

        // Guesses from many addresses at one account. Counted for addresses without an account as well,
        // so the answer says nothing about who has one.
        $tries = new Backoff('login:'.KnownDevice::bucket($this->email), free: 10, firstPause: 5, maxPause: 60);
        if ($wait = $tries->attempt()) {
            $this->dispatch('captcha-reset');
            throw ValidationException::withMessages(['email' => 'Too many failed sign-in attempts. Try again in '.Backoff::describe($wait).'.']);
        }

        $user = User::where('email', $this->email)->first();
        if (! $this->passwordMatches($user) || ! $user->is_active) {
            $this->dispatch('captcha-reset');
            RateLimiter::hit($accountKey, $lockout);
            RateLimiter::hit($ipKey, $lockout);

            $left = $maxAttempts - RateLimiter::attempts($accountKey);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.'
                .($left > 0 && $left <= 2 ? " {$left} ".str('attempt')->plural($left).' left before sign-in is locked for '.($lockout / 60).' minutes.' : '')]);
        }

        RateLimiter::clear($accountKey);
        $tries->clear();
        Auth::getProvider()->rehashPasswordIfRequired($user, ['password' => $this->password]);
        $this->reset('password');

        if (app(SignIn::class)->firstStepDone($user, $this->remember)) {
            return $this->redirectIntended(route('home'), navigate: true);
        }
        $this->secondStep = true;
    }

    /** Off to Google; GoogleLoginController takes over when the browser comes back. */
    public function google(SignInMethods $methods)
    {
        abort_if($this->setup || $this->setupLocked || ! $methods->google(), 403);

        return $this->redirect(GoogleLoginController::signIn($methods));
    }

    public function verifyCode(TwoFactor $twoFactor, SignIn $signIn)
    {
        $user = $signIn->pendingUser();
        if (! $user) {
            $this->startOver();
            throw ValidationException::withMessages(['email' => 'That took too long. Please sign in again.']);
        }

        $this->validate(['code' => 'required|string|max:64']);
        $code = $this->code;
        $this->reset('code');
        $twoFactor->check($user, $code, 'code', KnownDevice::bucket($user->email));

        $signIn->secondStepDone($user);

        return $this->redirectIntended(route('home'), navigate: true);
    }

    public function startOver(): void
    {
        app(SignIn::class)->forget();
        $this->reset('secondStep', 'code', 'password');
        $this->resetErrorBag();
    }

    /** An address without an account takes as long as a wrong password. */
    private function passwordMatches(?User $user): bool
    {
        $nobody = sprintf('$2y$%02d$%s', (int) config('hashing.bcrypt.rounds', 12), str_repeat('.', 53));

        return Hash::check($this->password, $user->password ?? $nobody) && $user !== null;
    }

    private function createAdmin()
    {
        // Only possible while no user exists yet, and only for a visitor mount() allowed.
        abort_if(! $this->setup || User::count() > 0, 403);

        $this->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:10',
        ]);

        $user = User::create([
            'name' => $this->name,
            'email' => $this->email,
            'password' => $this->password,
            'role_id' => Role::owner()?->id,
            'last_login_at' => now(),
        ]);
        Auth::login($user);
        session()->regenerate();

        return $this->redirect(route('home'), navigate: true);
    }

    public function render(Captcha $captcha, SignInMethods $methods)
    {
        $google = ! $this->setup && ! $this->setupLocked && $methods->google();
        $password = ! $google || $methods->password();
        $active = $password && ! $this->setup && ! $this->secondStep && $captcha->enabled();

        return view('livewire.auth.login', [
            'google' => $google,
            'passwordForm' => $password,
            'captchaMode' => $active ? $captcha->mode() : 'off',
            'captchaSiteKey' => $active ? $captcha->siteKey() : null,
        ]);
    }
}
