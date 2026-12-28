<?php

namespace Tests\Feature;

use App\Auth\SignInMethods;
use App\Livewire\ConfirmIdentity;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use Tests\Support\UsesDevices;
use Tests\TestCase;

/** The step before /dashboard/account. */
class ConfirmIdentityTest extends TestCase
{
    use RefreshDatabase, UsesDevices;

    private const ACCOUNT = '/dashboard/account';

    private const CONFIRM = '/dashboard/account/confirm';

    private const CALLBACK = '/login/google/callback';

    public function test_the_account_page_opens_after_the_password_and_closes_again(): void
    {
        $user = $this->userWithRole('Viewer');
        $device = $this->signIn($user);

        // Having just signed in does not count.
        $this->visit($device, self::ACCOUNT)->assertRedirect(route('account.confirm'));
        $this->confirmIdentity($device, 'wrong')->assertOk();
        $this->visit($device, self::ACCOUNT)->assertRedirect(route('account.confirm'));

        $this->confirmIdentity($device)->assertOk();
        $page = $this->visit($device, self::ACCOUNT)->assertOk()->assertDontSee('Current password')->getContent();
        $this->visit($device, self::CONFIRM)->assertRedirect(route('account'));

        $this->travel(16)->minutes();
        $this->visit($device, self::ACCOUNT)->assertRedirect(route('account.confirm'));
        // The page that is still open can do nothing either.
        $this->update($device, $this->snapshot($page), ['new_password' => 'taken-over-now'], 'changePassword')->assertRedirect(route('account.confirm'));
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->visit($device)->assertOk();
    }

    public function test_it_does_not_count_for_the_next_user_or_another_device(): void
    {
        $user = $this->userWithRole('Viewer');
        $here = $this->signIn($user);
        $there = $this->signIn($user);
        $this->confirmIdentity($here);
        $this->visit($there, self::ACCOUNT)->assertRedirect(route('account.confirm'));

        $confirmed = $here['session']['identity_confirmed'];
        $other = $this->signIn($this->owner());
        $other['session']['identity_confirmed'] = $confirmed;
        $this->visit($other, self::ACCOUNT)->assertRedirect(route('account.confirm'));
    }

    public function test_the_password_cannot_be_guessed(): void
    {
        $page = Livewire::actingAs($this->userWithRole('Viewer'))->test(ConfirmIdentity::class);
        for ($i = 0; $i < 6; $i++) {
            $page->set('password', 'wrong')->call('confirm')->assertHasErrors('password');
        }
        $page->set('password', 'password')->call('confirm')->assertSee('Too many tries. Try again in 30 seconds.');

        $this->travel(31)->seconds();
        $page->call('confirm')->assertHasNoErrors()->assertRedirect(route('account'));
    }

    public function test_google_confirms_without_showing_anything(): void
    {
        $device = $this->signIn($this->connected());

        $address = $this->callAction($device, self::CONFIRM, [], 'google')->assertOk()->json('components.0.effects.redirect');
        parse_str((string) parse_url($address, PHP_URL_QUERY), $query);
        $this->assertSame('none', $query['prompt']);
        $this->assertSame('google-1', $query['login_hint']);

        $this->answerAs('google-1');
        $this->visit($device, self::CALLBACK.'?code=abc')->assertRedirect(route('account'));
        $this->visit($device, self::ACCOUNT)->assertOk();
    }

    public function test_google_asks_when_the_browser_has_no_session_there(): void
    {
        $device = $this->signIn($this->connected());
        $this->callAction($device, self::CONFIRM, [], 'google');

        $this->visit($device, self::CALLBACK.'?error=interaction_required')->assertRedirect(route('account.confirm'));
        $page = $this->visit($device, self::CONFIRM)->assertOk()->assertSee('not signed in to your Google account')->assertSee('Sign in to Google')->getContent();
        $this->visit($device, self::ACCOUNT)->assertRedirect(route('account.confirm'));

        $address = $this->update($device, $this->snapshot($page), [], 'google')->json('components.0.effects.redirect');
        $this->assertStringContainsString('prompt=select_account', $address);
        $this->visit($device, self::CALLBACK.'?error=access_denied')->assertRedirect(route('account.confirm'));
        $this->visit($device, self::ACCOUNT)->assertRedirect(route('account.confirm'));
    }

    public function test_another_google_account_does_not_count(): void
    {
        $user = $this->connected();
        $device = $this->signIn($user);
        $this->callAction($device, self::CONFIRM, [], 'google');

        $this->answerAs('google-2');
        $this->visit($device, self::CALLBACK.'?code=abc')->assertRedirect(route('account.confirm'))->assertSessionHas('google_error');
        $this->visit($device, self::ACCOUNT)->assertRedirect(route('account.confirm'));
        $this->assertSame('google-1', $user->fresh()->google_id);
    }

    public function test_only_the_ways_that_work_are_offered(): void
    {
        // Not connected: only the password.
        $viewer = $this->userWithRole('Viewer');
        $this->enableGoogle();
        Livewire::actingAs($viewer)->test(ConfirmIdentity::class)->assertDontSee('Confirm with Google')->assertSee('id="c-password"', false)
            ->call('google')->assertForbidden();
        // Also when password sign-in is off, or they could never connect Google.
        Setting::put('password_login', false);
        Livewire::actingAs($viewer)->test(ConfirmIdentity::class)->set('password', 'password')->call('confirm')->assertRedirect(route('account'));
        session()->forget('identity_confirmed');

        $user = $this->connected();
        Livewire::actingAs($user)->test(ConfirmIdentity::class)->assertSee('Confirm with Google')->assertDontSee('id="c-password"', false)
            ->set('password', 'password')->call('confirm')->assertForbidden();
        Setting::put('password_login', true);
        Livewire::actingAs($user)->test(ConfirmIdentity::class)->assertSee('Confirm with Google')->assertSee('Use your password');
        Setting::put('google_login', false);
        Livewire::actingAs($user)->test(ConfirmIdentity::class)->assertDontSee('Confirm with Google')->assertSee('id="c-password"', false);
    }

    private function enableGoogle(): void
    {
        Setting::put('google_client_id', '123-abc.apps.googleusercontent.com');
        SignInMethods::storeGoogleSecret('GOCSPX-secret');
        Setting::put('google_login', true);
    }

    private function connected(): User
    {
        $this->enableGoogle();
        $user = $this->owner();
        $user->forceFill(['google_id' => 'google-1', 'google_email' => 'raka@gmail.com'])->save();

        return $user;
    }

    private function answerAs(string $id): void
    {
        Socialite::fake('google', GoogleUser::fake(['id' => $id, 'email' => 'raka@gmail.com'])->setRaw(['sub' => $id, 'email' => 'raka@gmail.com', 'email_verified' => true]));
    }
}
