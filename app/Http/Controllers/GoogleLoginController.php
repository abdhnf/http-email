<?php

namespace App\Http\Controllers;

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
 * Where Google sends the browser back to, for a sign-in and for "Connect Google" on the account page.
 * Google never creates an account here: it only opens one that already exists.
 */
class GoogleLoginController extends Controller
{
    /** Session key: what the browser was sent to Google for. */
    private const INTENT = 'google_intent';

    private const NO_ACCOUNT = 'No active account here uses this Google address. Ask an owner to add you.';

    /** The address at Google to send the browser to. */
    public static function start(SignInMethods $methods, bool $remember = false, ?User $connect = null): string
    {
        session()->put(self::INTENT, ['remember' => $remember, 'connect' => $connect?->id]);

        return $methods->googleProvider()->redirect()->getTargetUrl();
    }

    public function __invoke(Request $request, SignInMethods $methods, SignIn $signIn): RedirectResponse
    {
        $intent = $request->session()->pull(self::INTENT) ?? ['remember' => false, 'connect' => null];
        $me = $request->user();
        if ($me && $me->id !== $intent['connect']) {
            return redirect()->route('home');
        }
        $page = $me ? 'account' : 'login';

        if (! $me && $intent['connect']) {
            return $this->refuse($page, 'Your session has ended. Sign in, then connect Google again.');
        }
        if (! $methods->google()) {
            return $this->refuse($page, 'Signing in with Google is turned off.');
        }
        if ($request->query('error') === 'access_denied') {
            return $this->refuse($page, 'You cancelled at Google. Nothing was changed.');
        }

        try {
            $google = $methods->googleProvider()->user();
        } catch (InvalidStateException) {
            return $this->refuse($page, 'That took too long, or it was started in another browser. Please try again.');
        } catch (Throwable $e) {
            report($e);

            return $this->refuse($page, 'Google did not confirm the sign-in. Try again; if it keeps failing, an owner has to check the Google keys under Settings.');
        }
        if (! $google->getId()) {
            return $this->refuse($page, 'Google did not say who you are. Please try again.');
        }
        $methods->noteGoogleWorks();

        if ($me) {
            return $this->connect($me, $google);
        }

        $user = $this->userFor($google);
        if (is_string($user)) {
            return $this->refuse($page, $user);
        }

        return $signIn->firstStepDone($user, $intent['remember']) ? redirect()->intended(route('home')) : redirect()->route('login');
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
            return $user->is_active ? $user : self::NO_ACCOUNT;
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
        $user->forceFill(['google_id' => $google->getId(), 'google_email' => $google->getEmail()])->save();

        return $user;
    }

    private function refuse(string $page, string $message): RedirectResponse
    {
        return redirect()->route($page)->with('google_error', $message);
    }
}
