<?php

namespace App\Http\Controllers;

use App\Auth\ConfirmedIdentity;
use App\Auth\SignIn;
use App\Auth\SignInMethods;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as GoogleUser;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

/**
 * Where Google sends the browser back to: for a sign-in, for "Connect" on the account page, and to confirm
 * who somebody is before that page opens.
 * Google never creates an account here: it only opens one that already exists.
 */
class GoogleLoginController extends Controller
{
    /** Session key: what the browser was sent to Google for. */
    private const INTENT = 'google_intent';

    private const NO_ACCOUNT = 'No active account here uses this Google address. Ask an owner to add you.';

    /** @return string the address at Google to send the browser to */
    public static function signIn(SignInMethods $methods): string
    {
        return self::start($methods, ['for' => 'login']);
    }

    public static function connecting(SignInMethods $methods, User $user): string
    {
        return self::start($methods, ['for' => 'account', 'user' => $user->id]);
    }

    /**
     * Ask Google whether the connected account is the one in this browser.
     *
     * @param  bool  $silent  without showing anything; fails when the browser is not signed in to Google
     */
    public static function confirm(SignInMethods $methods, User $user, bool $silent): string
    {
        return self::start($methods, ['for' => 'account.confirm', 'user' => $user->id, 'silent' => $silent],
            ['login_hint' => $user->google_id] + ($silent ? ['prompt' => 'none'] : []));
    }

    private static function start(SignInMethods $methods, array $intent, array $parameters = []): string
    {
        session()->put(self::INTENT, $intent);

        return $methods->googleProvider($parameters)->redirect()->getTargetUrl();
    }

    public function __invoke(Request $request, SignInMethods $methods, SignIn $signIn): RedirectResponse
    {
        $intent = ($request->session()->pull(self::INTENT) ?? []) + ['for' => 'login', 'user' => null, 'silent' => false];
        // Also the page to go back to.
        $for = $intent['for'];
        $me = $request->user();
        if ($me && $me->id !== $intent['user']) {
            return redirect()->route('home');
        }
        if (! $me && $intent['user']) {
            return $this->refuse('login', 'Your session has ended. Sign in, then try again.');
        }
        if (! $methods->google()) {
            return $this->refuse($for, 'Signing in with Google is turned off.');
        }
        if ($intent['silent'] && $request->query('error')) {
            return $this->refuse($for, 'This browser is not signed in to your Google account any more. Continue to sign in there.')->with('google_needs_screen', true);
        }
        if ($request->query('error') === 'access_denied') {
            return $this->refuse($for, 'You cancelled at Google. Nothing was changed.');
        }

        try {
            $google = $methods->googleProvider()->user();
        } catch (InvalidStateException) {
            return $this->refuse($for, 'That took too long, or it was started in another browser. Please try again.');
        } catch (Throwable $e) {
            report($e);

            return $this->refuse($for, 'Google did not confirm the sign-in. Try again; if it keeps failing, an owner has to check the Google keys under Settings.');
        }
        if (! $google->getId()) {
            return $this->refuse($for, 'Google did not say who you are. Please try again.');
        }
        $methods->noteGoogleWorks();

        if ($me) {
            return $for === 'account.confirm' ? $this->confirmed($me, $google) : $this->connect($me, $google);
        }

        $user = $this->userFor($google);
        if (is_string($user)) {
            return $this->refuse($for, $user);
        }

        // "Keep me signed in" is only for passwords: with Google, signing in again is one click.
        return $signIn->firstStepDone($user, remember: false) ? redirect()->intended(route('home')) : redirect()->route('login');
    }

    private function confirmed(User $me, GoogleUser $google): RedirectResponse
    {
        if ($me->google_id === null || ! hash_equals($me->google_id, (string) $google->getId())) {
            return $this->refuse('account.confirm', 'That is not the Google account connected here.')->with('google_needs_screen', true);
        }
        $this->link($me, $google);
        ConfirmedIdentity::remember($me);

        return redirect()->route('account');
    }

    private function connect(User $me, GoogleUser $google): RedirectResponse
    {
        if (User::where('google_id', $google->getId())->whereKeyNot($me->id)->exists()) {
            return $this->refuse('account', 'This Google account is already connected to another user.');
        }
        $this->link($me, $google);

        return redirect()->route('account')->with('toast', 'Google is connected');
    }

    /** @return User|string the user, or why nobody can be signed in */
    private function userFor(GoogleUser $google): User|string
    {
        if ($user = User::where('google_id', $google->getId())->first()) {
            return $user->is_active ? $this->link($user, $google) : self::NO_ACCOUNT;
        }

        $email = Str::lower((string) $google->getEmail());
        $matches = $email === '' ? collect() : User::whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        if (! ($google->getRaw()['email_verified'] ?? false)) {
            return 'Google has not verified this email address yet.';
        }
        if ($matches->count() !== 1 || ! $matches[0]->is_active) {
            return self::NO_ACCOUNT;
        }
        if ($matches[0]->google_id !== null) {
            return 'Your account here is connected to a different Google account. Sign in with that one.';
        }
        // For other addresses Google checked the mailbox once, maybe years ago; its owner may have changed since.
        if (! str_ends_with($email, '@gmail.com') && empty($google->getRaw()['hd'])) {
            return 'Google does not manage this address, so it cannot prove that the account here is yours. Sign in with your password once and connect Google under Your account.';
        }

        return $this->link($matches[0], $google);
    }

    private function link(User $user, GoogleUser $google): User
    {
        $user->forceFill([
            'google_id' => $google->getId(),
            'google_email' => $google->getEmail() ?? $user->google_email,
            'google_photo' => $this->photo($google),
        ])->save();

        return $user;
    }

    /** Every user of the dashboard loads it, so only an address at Google will do. */
    private function photo(GoogleUser $google): ?string
    {
        $url = (string) $google->getAvatar();
        $ok = parse_url($url, PHP_URL_SCHEME) === 'https' && str_ends_with((string) parse_url($url, PHP_URL_HOST), '.googleusercontent.com');

        return $ok ? $url : null;
    }

    private function refuse(string $page, string $message): RedirectResponse
    {
        return redirect()->route($page)->with('google_error', $message);
    }
}
