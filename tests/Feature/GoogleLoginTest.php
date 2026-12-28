<?php

namespace Tests\Feature;

use App\Auth\SignInMethods;
use App\Auth\TwoFactor;
use App\Livewire\Account;
use App\Livewire\Auth\Login;
use App\Livewire\Settings;
use App\Livewire\Users;
use App\Models\Setting;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\Support\UsesDevices;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase, UsesDevices;

    private const CLIENT = '123-abc.apps.googleusercontent.com';

    // ---- signing in ----

    public function test_a_google_address_opens_the_account_with_that_address(): void
    {
        $this->enableGoogle();
        $user = $this->owner(['email' => 'Raka@Gmail.com']);

        $this->returnFromGoogle('raka@gmail.com')->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('google-1', $user->fresh()->google_id);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->get('/dashboard')->assertOk();
    }

    public function test_a_connected_account_opens_whatever_its_addresses_are(): void
    {
        $this->enableGoogle();
        $user = $this->connect($this->owner(['email' => 'raka@acme.test']));

        $this->returnFromGoogle('new-address@gmail.com')->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_strangers_do_not_get_an_account(): void
    {
        $this->enableGoogle();
        $this->owner();

        $this->returnFromGoogle('stranger@gmail.com')->assertRedirect(route('login'));
        $this->get('/login')->assertSee('No active account here uses this Google address.');
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_a_deactivated_user_stays_out(): void
    {
        $this->enableGoogle();
        $this->owner(['email' => 'raka@gmail.com', 'is_active' => false]);
        $this->connect($this->owner(['is_active' => false]), 'google-2');

        $this->returnFromGoogle('raka@gmail.com')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->returnFromGoogle('other@gmail.com', id: 'google-2')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_address_is_only_trusted_when_google_manages_it(): void
    {
        $this->enableGoogle();
        $user = $this->owner(['email' => 'raka@acme.test']);

        $this->returnFromGoogle('raka@acme.test')->assertSessionHas('google_error');
        $this->assertGuest();
        $this->returnFromGoogle('raka@acme.test', ['hd' => 'acme.test', 'email_verified' => false])->assertSessionHas('google_error');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);

        // Google Workspace.
        $this->returnFromGoogle('raka@acme.test', ['hd' => 'acme.test']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_second_google_account_with_the_same_address_is_refused(): void
    {
        $this->enableGoogle();
        $user = $this->connect($this->owner(['email' => 'raka@gmail.com']), 'google-old');

        $this->returnFromGoogle('raka@gmail.com')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('google-old', $user->fresh()->google_id);
    }

    public function test_the_second_step_is_still_needed(): void
    {
        $this->enableGoogle();
        $user = $this->owner(['email' => 'raka@gmail.com']);
        app(TwoFactor::class)->start($user);
        $code = fn () => app(Google2FA::class)->oathTotp($user->fresh()->two_factor_secret, intdiv(now()->timestamp, 30));
        app(TwoFactor::class)->confirm($user, $code());
        $this->travel(1)->minutes();

        $this->returnFromGoogle('raka@gmail.com')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');

        Livewire::test(Login::class)->assertSet('secondStep', true)
            ->set('code', $code())->call('verifyCode')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(Cookie::hasQueued(Auth::guard()->getRecallerName()));
    }

    public function test_keep_me_signed_in_is_only_for_passwords(): void
    {
        $this->enableGoogle();
        $this->owner(['email' => 'raka@gmail.com']);
        Socialite::fake('google', $this->googleUser('raka@gmail.com'));

        Livewire::test(Login::class)->set('remember', true)->call('google')->assertRedirect('https://socialite.fake/google/authorize');
        $this->get('/login/google/callback?code=abc&state='.session('state'))->assertCookieMissing(Auth::guard()->getRecallerName());
        $this->assertAuthenticated();
        $this->signOut();

        $this->assertSame(1, substr_count(Livewire::test(Login::class)->html(), 'Keep me signed in'));
        Setting::put('password_login', false);
        Livewire::test(Login::class)->assertSee('Continue with Google')->assertDontSee('Keep me signed in');
    }

    public function test_the_photo_at_google_becomes_the_avatar(): void
    {
        $this->enableGoogle();
        $user = $this->owner(['email' => 'raka@gmail.com']);
        $first = 'https://lh3.googleusercontent.com/a/first=s96-c';
        $second = 'https://lh3.googleusercontent.com/a/second=s96-c';

        $this->returnFromGoogle('raka@gmail.com', photo: $first)->assertRedirect(route('home'));
        $this->get('/dashboard')->assertSee($first)->assertSee('referrerpolicy="no-referrer"', false);
        $this->get('/dashboard/users')->assertSee($first);
        $this->signOut();

        // Every return from Google brings the newest one, also for somebody who was already connected.
        $this->returnFromGoogle('raka@gmail.com', photo: $second);
        $this->assertSame($second, $user->fresh()->google_photo);
        $this->signOut();

        // Nothing but Google's own photo server.
        foreach (['http://lh3.googleusercontent.com/a', 'https://evil.test/a.png', 'https://evilgoogleusercontent.com/a', 'javascript:alert(1)'] as $other) {
            $this->returnFromGoogle('raka@gmail.com', photo: $other);
            $this->assertNull($user->fresh()->google_photo);
            $this->signOut();
        }

        $this->returnFromGoogle('raka@gmail.com', photo: $first);
        Livewire::actingAs($user->fresh())->test(Account::class)->call('disconnectGoogle');
        $this->assertNull($user->fresh()->google_photo);
        $this->get('/dashboard')->assertDontSee('googleusercontent');
    }

    public function test_only_an_answer_to_our_own_question_counts(): void
    {
        $this->enableGoogle();
        $user = $this->owner(['email' => 'raka@gmail.com']);

        $device = ['session' => [], 'cookies' => []];
        $address = $this->callAction($device, '/login', [], 'google')->assertOk()->json('components.0.effects.redirect');
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('https://accounts.google.com/', $address);
        $this->assertSame(self::CLIENT, $query['client_id']);
        $this->assertSame(SignInMethods::googleCallbackUrl(), $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);

        $answers = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'token', 'expires_in' => 3600, 'scope' => 'openid'])),
            new Response(200, [], json_encode(['sub' => 'google-1', 'email' => 'raka@gmail.com', 'email_verified' => true, 'name' => 'Raka'])),
        ]);
        Socialite::driver('google')->setHttpClient(new Client(['handler' => HandlerStack::create($answers)]));

        $other = $device;
        $this->visit($other, '/login/google/callback?code=abc&state=made-up')->assertSessionHas('google_error');
        $this->assertGuest();
        $this->assertCount(2, $answers);

        $this->visit($device, '/login/google/callback?code=abc&state='.$query['state'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(app(SignInMethods::class)->googleWorks());
    }

    public function test_problems_at_google_are_explained(): void
    {
        $this->enableGoogle();
        $this->owner();

        $this->get('/login/google/callback?error=access_denied')->assertRedirect(route('login'));
        $this->get('/login')->assertSee('You cancelled at Google');

        Socialite::fake('google', fn () => throw new RuntimeException('invalid_client'));
        $this->get('/login/google/callback?code=abc');
        $this->get('/login')->assertSee('an owner has to check the Google keys')->assertDontSee('invalid_client');
        $this->assertFalse(app(SignInMethods::class)->googleWorks());
    }

    // ---- the sign-in page ----

    public function test_the_page_shows_the_methods_that_are_on(): void
    {
        $this->owner(['email' => 'raka@gmail.com']);
        $this->get('/login')->assertDontSee('Continue with Google')->assertDontSee('Use email and password')->assertSee('id="password"', false);

        $this->enableGoogle();
        $this->get('/login')->assertSee('Continue with Google')->assertSee('Use email and password')->assertSee('id="password"', false)->assertSee('aria-expanded="false"', false);

        Setting::put('password_login', false);
        $this->get('/login')->assertSee('Continue with Google')->assertDontSee('Use email and password')->assertDontSee('id="password"', false);
        Livewire::test(Login::class)->set('email', 'raka@gmail.com')->set('password', 'password')->call('login')
            ->assertHasErrors('email')->assertSee('Signing in with a password is turned off.');
        $this->assertGuest();
    }

    public function test_google_off_means_off(): void
    {
        $user = $this->connect($this->owner());
        $this->enableGoogle();
        Setting::put('google_login', false);

        Livewire::test(Login::class)->call('google')->assertForbidden();
        $this->returnFromGoogle('raka@gmail.com')->assertRedirect(route('login'));
        $this->assertGuest();
        Livewire::actingAs($user)->test(Account::class)->assertDontSee('Connect Google')->call('connectGoogle')->assertForbidden();
    }

    public function test_the_first_admin_is_made_with_a_password(): void
    {
        $this->enableGoogle();
        $this->get('/login')->assertDontSee('Continue with Google')->assertSee('id="password"', false);
        Livewire::test(Login::class)->call('google')->assertForbidden();
    }

    public function test_the_password_comes_back_when_google_cannot_be_used(): void
    {
        $this->owner(['email' => 'raka@gmail.com']);
        $this->enableGoogle();
        Setting::put('password_login', false);
        Setting::put('google_client_secret', 'unreadable after a new APP_KEY');

        $this->get('/login')->assertDontSee('Continue with Google');
        Livewire::test(Login::class)->set('email', 'raka@gmail.com')->set('password', 'password')->call('login')->assertHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_the_command_turns_passwords_back_on(): void
    {
        $this->enableGoogle();
        Setting::put('password_login', false);
        $this->artisan('app:password-login-on')->assertSuccessful();
        $this->assertTrue(app(SignInMethods::class)->password());
    }

    // ---- connecting ----

    public function test_connecting_another_address(): void
    {
        $this->enableGoogle();
        $user = $this->userWithRole('Viewer');
        Socialite::fake('google', $this->googleUser('private@gmail.com'));

        Livewire::actingAs($user)->test(Account::class)->call('connectGoogle')->assertRedirect('https://socialite.fake/google/authorize');

        $this->actingAs($user)->withSession(['google_intent' => session('google_intent')])
            ->get('/login/google/callback?code=abc')->assertRedirect(route('account'));
        $this->assertSame('private@gmail.com', $user->fresh()->google_email);
    }

    public function test_a_google_account_belongs_to_one_user(): void
    {
        $this->enableGoogle();
        $this->connect($this->owner());
        $user = $this->userWithRole('Viewer');
        Socialite::fake('google', $this->googleUser('raka@gmail.com'));

        $this->actingAs($user)->withSession(['google_intent' => ['for' => 'account', 'user' => $user->id]])
            ->get('/login/google/callback?code=abc')->assertRedirect(route('account'))->assertSessionHas('google_error');
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_an_answer_without_a_request_to_connect_changes_nothing(): void
    {
        $this->enableGoogle();
        $user = $this->userWithRole('Viewer');
        Socialite::fake('google', $this->googleUser('attacker@gmail.com'));

        $this->actingAs($user)->get('/login/google/callback?code=abc')->assertRedirect(route('home'));
        $this->actingAs($user)->withSession(['google_intent' => ['for' => 'account', 'user' => $user->id + 1]])
            ->get('/login/google/callback?code=abc')->assertRedirect(route('home'));
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_connecting_after_the_session_ended_signs_nobody_in(): void
    {
        $this->enableGoogle();
        $user = $this->owner(['email' => 'raka@gmail.com']);
        Socialite::fake('google', $this->googleUser('raka@gmail.com'));

        $this->withSession(['google_intent' => ['for' => 'account', 'user' => $user->id]])
            ->get('/login/google/callback?code=abc')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_disconnecting_needs_another_way_in(): void
    {
        $this->enableGoogle();
        $user = $this->connect($this->owner());
        Setting::put('password_login', false);
        Livewire::actingAs($user)->test(Account::class)->call('disconnectGoogle')->assertForbidden();
        $this->assertNotNull($user->fresh()->google_id);

        Setting::put('password_login', true);
        Livewire::actingAs($user)->test(Account::class)->call('disconnectGoogle')->assertHasNoErrors();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_a_new_address_disconnects_google(): void
    {
        $user = $this->connect($this->userWithRole('Viewer'));
        $page = Livewire::actingAs($this->owner())->test(Users::class);

        $page->call('edit', $user->id)->set('form.name', 'Renamed')->call('save')->assertHasNoErrors();
        $this->assertNotNull($user->fresh()->google_id);
        $page->call('edit', $user->id)->set('form.email', 'successor@acme.test')->call('save')->assertHasNoErrors();
        $this->assertNull($user->fresh()->google_id);
    }

    // ---- settings ----

    public function test_an_owner_turns_google_on(): void
    {
        $page = Livewire::actingAs($this->owner())->test(Settings::class)->set('google_login', true);
        $page->call('saveSignIn')->assertHasErrors(['google_client_id', 'google_client_secret']);
        $page->set('google_client_id', 'not-a-client')->set('google_client_secret', 'GOCSPX-secret')->call('saveSignIn')->assertHasErrors('google_client_id');
        $page->set('google_client_id', ' '.self::CLIENT.' ')->call('saveSignIn')->assertHasNoErrors()->assertSet('google_client_secret', '');

        $this->assertTrue(app(SignInMethods::class)->google());
        $this->assertTrue(app(SignInMethods::class)->password());
        $this->assertStringNotContainsString('GOCSPX-secret', (string) Setting::get('google_client_secret'));
        Livewire::test(Settings::class)->assertDontSee('GOCSPX-secret')->assertSee(SignInMethods::googleCallbackUrl());
    }

    public function test_only_owners_change_how_people_sign_in(): void
    {
        $user = $this->userWithRole('Viewer');
        $user->role->update(['permissions' => ['manage_settings']]);
        $this->enableGoogle();

        $page = Livewire::actingAs($user->fresh())->test(Settings::class)->assertOk()->assertDontSee('Sign-in methods')->assertSet('google_client_id', '');
        $page->call('saveSignIn')->assertForbidden();
        Livewire::actingAs($user->fresh())->test(Settings::class)->call('forgetGoogleKeys')->assertForbidden();
    }

    public function test_passwords_are_only_turned_off_when_google_is_proven_to_work(): void
    {
        $owner = $this->owner();
        Livewire::actingAs($owner)->test(Settings::class)->set('password_login', false)->call('saveSignIn')->assertHasErrors('password_login');

        $this->enableGoogle();
        $off = fn () => Livewire::actingAs($owner->fresh())->test(Settings::class)->set('password_login', false);

        // Connected, but with other keys than the ones saved now.
        $this->connect($owner);
        $off()->call('saveSignIn')->assertHasErrors('password_login');
        // The keys work, but for somebody else.
        app(SignInMethods::class)->noteGoogleWorks();
        $owner->forceFill(['google_id' => null])->save();
        $off()->call('saveSignIn')->assertHasErrors('password_login');

        $this->connect($owner);
        $off()->set('google_client_secret', 'another')->call('saveSignIn')->assertHasErrors('password_login');
        $off()->set('google_login', false)->call('saveSignIn')->assertHasErrors('password_login');
        $this->assertTrue(app(SignInMethods::class)->password());

        $off()->call('saveSignIn')->assertHasNoErrors();
        $this->assertFalse(app(SignInMethods::class)->password());

        // New keys are not proven, so they need the password as a way back.
        Livewire::actingAs($owner->fresh())->test(Settings::class)->assertSet('password_login', false)
            ->set('google_client_secret', 'another')->call('saveSignIn')->assertHasErrors('password_login')
            ->set('password_login', true)->call('saveSignIn')->assertHasNoErrors();
        $this->assertFalse(app(SignInMethods::class)->googleWorks());
    }

    public function test_removing_the_keys_brings_the_password_back(): void
    {
        $this->enableGoogle();
        Setting::put('password_login', false);
        Livewire::actingAs($this->owner())->test(Settings::class)->call('forgetGoogleKeys')->assertHasNoErrors()->assertSet('password_login', true);
        $this->assertFalse(app(SignInMethods::class)->google());
        $this->assertNull(Setting::get('google_client_secret'));
    }

    // ---- helpers ----

    private function enableGoogle(): void
    {
        Setting::put('google_client_id', self::CLIENT);
        SignInMethods::storeGoogleSecret('GOCSPX-secret');
        Setting::put('google_login', true);
    }

    private function connect(User $user, string $id = 'google-1'): User
    {
        $user->forceFill(['google_id' => $id, 'google_email' => 'raka@gmail.com'])->save();

        return $user;
    }

    private function googleUser(string $email, array $raw = [], string $id = 'google-1'): GoogleUser
    {
        return GoogleUser::fake(['id' => $id, 'name' => 'Raka', 'email' => $email])
            ->setRaw($raw + ['sub' => $id, 'email' => $email, 'email_verified' => true]);
    }

    private function returnFromGoogle(string $email, array $raw = [], string $id = 'google-1', ?string $photo = null): TestResponse
    {
        $user = $this->googleUser($email, $raw, $id);
        $user->avatar = $photo;
        Socialite::fake('google', $user);

        return $this->withSession(['google_intent' => ['for' => 'login']])->get('/login/google/callback?code=abc');
    }

    private function signOut(): void
    {
        $this->post('/logout');
        Auth::forgetGuards();
    }
}
