<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Livewire\Account;
use App\Livewire\Auth\Login;
use App\Livewire\Settings;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\UsesDevices;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase, UsesDevices;

    /** @var list<string> */
    private array $recoveryCodes = [];

    // ---- signing in ----

    public function test_the_right_password_without_a_code_opens_nothing(): void
    {
        $user = $this->protect($this->owner());
        $device = $this->signIn($user, remember: true);

        $this->assertGuest();
        $this->assertArrayNotHasKey(Auth::guard()->getRecallerName(), $device['cookies']);
        $this->visit($device, '/dashboard')->assertRedirect('/login');

        // An action of a page that was open in this browser before.
        $other = $this->userWithRole('Viewer');
        $signedIn = $this->signIn($other);
        $snapshot = $this->snapshot($this->visit($signedIn, '/dashboard/account')->getContent());
        $this->update($device, $snapshot, ['current_password' => 'password', 'new_password' => 'taken-over-now'], 'changePassword')->assertRedirect();
        $this->assertTrue(Auth::getProvider()->validateCredentials($other->fresh(), ['password' => 'password']));
        $this->assertTrue(Auth::getProvider()->validateCredentials($user->fresh(), ['password' => 'password']));
    }

    public function test_a_code_completes_the_sign_in(): void
    {
        $user = $this->protect($this->owner());

        $page = $this->passwordStep($user);
        $page->assertSet('secondStep', true)->assertSee('Enter your code');
        $page->set('code', $this->code($user))->call('verifyCode')->assertHasNoErrors()->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_code_works_once(): void
    {
        $user = $this->protect($this->owner());
        $code = $this->code($user);
        $this->passwordStep($user)->set('code', $code)->call('verifyCode')->assertHasNoErrors();

        $this->passwordStep($user)->set('code', $code)->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_an_old_code_is_refused(): void
    {
        $user = $this->protect($this->owner());
        $code = $this->code($user);

        $this->travel(2)->minutes();
        $this->passwordStep($user)->set('code', $code)->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_works_once(): void
    {
        $user = $this->protect($this->owner());
        $this->assertCount(10, array_unique($this->recoveryCodes));
        $stored = DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString($this->recoveryCodes[0], $stored->two_factor_recovery_codes);
        $this->assertStringNotContainsString($user->two_factor_secret, $stored->two_factor_secret);

        // Typed in capitals and without the dashes.
        $typed = strtoupper(str_replace('-', '', $this->recoveryCodes[0]));
        $this->passwordStep($user)->set('code', $typed)->call('verifyCode')->assertHasNoErrors();
        $this->assertCount(9, $user->fresh()->two_factor_recovery_codes);

        $this->passwordStep($user)->set('code', $this->recoveryCodes[0])->call('verifyCode')->assertHasErrors('code');
        $this->assertGuest();
    }

    public function test_guessing_codes_is_slowed_down(): void
    {
        $user = $this->protect($this->owner());
        $page = $this->passwordStep($user);
        for ($i = 0; $i < 6; $i++) {
            $page->set('code', '000000')->call('verifyCode')->assertHasErrors('code');
        }

        // Entering the password again does not start a new count.
        $page = $this->passwordStep($user);
        $page->set('code', $this->code($user))->call('verifyCode')->assertSee('Too many wrong codes');
        $this->assertGuest();

        $this->travel(31)->seconds();
        $page->set('code', $this->code($user))->call('verifyCode')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_second_step_ends_after_ten_minutes_and_when_the_account_changes(): void
    {
        $user = $this->protect($this->owner());
        $page = $this->passwordStep($user);
        $this->travel(11)->minutes();
        $page->set('code', $this->code($user))->call('verifyCode')->assertHasErrors('email')->assertSet('secondStep', false);

        $page = $this->passwordStep($user);
        $user->update(['password' => 'changed-meanwhile']);
        $page->set('code', $this->code($user))->call('verifyCode')->assertHasErrors('email');

        $page = $this->passwordStep($user, 'changed-meanwhile');
        $user->update(['is_active' => false]);
        $page->set('code', $this->code($user))->call('verifyCode')->assertHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_second_step_cannot_be_claimed_by_the_browser(): void
    {
        $this->protect($this->owner());
        Livewire::test(Login::class)->set('code', '000000')->call('verifyCode')->assertHasErrors('email');
        $this->assertGuest();
    }

    // ---- "Keep me signed in" ----

    public function test_a_cookie_from_after_the_second_step_keeps_working_and_one_from_before_does_not(): void
    {
        $user = $this->owner();
        $before = $this->signIn($user, remember: true);
        $openBefore = $this->signIn($user);
        $this->travel(1)->minutes();
        $this->protect($user);

        $closed = $this->withoutSession($before);
        $this->visit($closed)->assertRedirect('/login');
        $this->visit($openBefore)->assertRedirect('/login');

        $this->travel(1)->minutes();
        $this->useDevice(['session' => [], 'cookies' => []]);
        $this->passwordStep($user, remember: true)->set('code', $this->code($user))->call('verifyCode')->assertHasNoErrors();
        $after = $this->withoutSession($this->currentDevice(['session' => [], 'cookies' => []]));
        $this->visit($after)->assertOk();
    }

    // ---- the account page ----

    public function test_setting_it_up_needs_the_password_and_a_first_code(): void
    {
        $user = $this->owner();
        $device = $this->signIn($user, remember: true);
        $other = $this->signIn($user);
        $this->travel(1)->minutes();

        $this->callAction($device, '/dashboard/account', ['two_factor_password' => 'wrong'], 'startTwoFactor')->assertOk();
        $this->assertNull($user->fresh()->two_factor_secret);

        $started = $this->callAction($device, '/dashboard/account', ['two_factor_password' => 'password'], 'startTwoFactor')->assertOk();
        $this->assertStringContainsString('<svg', $started->json('components.0.effects.html'));
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $wrong = $this->update($device, $started->json('components.0.snapshot'), ['code' => '000000'], 'confirmTwoFactor')->assertOk();
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $done = $this->update($device, $wrong->json('components.0.snapshot'), ['code' => $this->code($user->fresh())], 'confirmTwoFactor')->assertOk();
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->assertStringContainsString('Save your recovery codes', $done->json('components.0.effects.html'));

        // This device showed a code, the other one did not.
        $this->visit($device)->assertOk();
        $closed = $this->withoutSession($device);
        $this->visit($closed)->assertOk();
        $this->visit($other)->assertRedirect('/login');
    }

    public function test_turning_it_off_needs_the_password_and_a_code(): void
    {
        $user = $this->protect($this->owner());
        $this->actingAs($user);
        $page = Livewire::test(Account::class);

        $page->set('two_factor_password', 'password')->call('turnOffTwoFactor')->assertHasErrors('code');
        $page->set('two_factor_password', 'wrong')->set('code', $this->code($user))->call('turnOffTwoFactor')->assertHasErrors('two_factor_password');
        $page->set('two_factor_password', 'password')->set('code', '000000')->call('turnOffTwoFactor')->assertHasErrors('code');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $page->set('two_factor_password', 'password')->set('code', $this->code($user))->call('turnOffTwoFactor')->assertHasNoErrors();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_new_recovery_codes_replace_the_old_ones(): void
    {
        $user = $this->protect($this->owner());
        $old = $this->recoveryCodes;
        $this->actingAs($user);
        $page = Livewire::test(Account::class)->set('two_factor_password', 'password')->set('code', $this->code($user))
            ->call('replaceRecoveryCodes')->assertHasNoErrors();
        $this->assertCount(10, $page->get('recoveryCodes'));
        $page->call('hideRecoveryCodes')->assertSet('recoveryCodes', []);

        Auth::logout();
        $this->passwordStep($user)->set('code', $old[0])->call('verifyCode')->assertHasErrors('code');
    }

    public function test_the_setup_actions_do_nothing_out_of_order(): void
    {
        $user = $this->protect($this->owner());
        $this->actingAs($user);

        Livewire::test(Account::class)->call('confirmTwoFactor')->assertForbidden();
        Livewire::test(Account::class)->set('two_factor_password', 'password')->call('startTwoFactor')->assertForbidden();
        Livewire::test(Account::class)->call('cancelTwoFactor');
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    // ---- required for owners ----

    public function test_an_owner_without_it_only_reaches_the_account_page_while_it_is_required(): void
    {
        $owner = $this->owner();
        $viewer = $this->userWithRole('Viewer');
        $device = $this->signIn($owner);
        $users = $this->visit($device, '/dashboard/users')->assertOk()->getContent();
        Setting::put('require_owner_two_factor', true);

        $this->visit($device, '/dashboard')->assertRedirect(route('account'));
        $this->visit($device, '/dashboard/account')->assertOk()->assertSee('Owners need two-step verification');
        // A page that was already open.
        $this->update($device, $this->snapshot($users), [], 'edit', [$viewer->id])->assertRedirect(route('account'));

        $other = $this->signIn($viewer);
        $this->visit($other, '/dashboard/docs')->assertOk();
    }

    public function test_an_owner_cannot_turn_it_off_while_it_is_required(): void
    {
        $user = $this->protect($this->owner());
        Setting::put('require_owner_two_factor', true);
        $this->actingAs($user);

        Livewire::test(Account::class)->assertDontSee('Turn off')
            ->set('two_factor_password', 'password')->set('code', $this->code($user))->call('turnOffTwoFactor')->assertForbidden();
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    public function test_only_an_owner_can_require_it(): void
    {
        $this->actingAs($this->settingsManager());
        Livewire::test(Settings::class)->assertDontSee('Require it for owners')
            ->set('require_owner_two_factor', true)->call('saveTwoFactor')->assertForbidden();
        $this->assertFalse(Setting::get('require_owner_two_factor'));

        $this->actingAs($this->protect($this->owner()));
        Livewire::test(Settings::class)->set('require_owner_two_factor', true)->call('saveTwoFactor')->assertHasNoErrors();
        $this->assertTrue(Setting::get('require_owner_two_factor'));
    }

    public function test_owners_are_told_when_the_captcha_is_not_active(): void
    {
        $this->actingAs($this->owner());
        Livewire::test(Settings::class)->assertSee('The captcha is not active');

        $this->actingAs($this->settingsManager());
        Livewire::test(Settings::class)->assertDontSee('The captcha is not active');
    }

    // ---- a lost device ----

    public function test_the_command_resets_a_user_who_lost_their_device(): void
    {
        $user = $this->protect($this->owner());
        $this->passwordStep($user, remember: true)->set('code', $this->code($user))->call('verifyCode');
        $device = $this->withoutSession($this->currentDevice(['session' => [], 'cookies' => []]));

        $this->artisan('app:reset-2fa', ['email' => 'nobody@example.com'])->assertFailed();
        $this->artisan('app:reset-2fa', ['email' => $user->email])->assertSuccessful();

        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->visit($device)->assertRedirect('/login');
        $this->passwordStep($user)->assertSet('secondStep', false);
        $this->assertAuthenticatedAs($user);
    }

    // ---- limits on passwords ----

    public function test_guesses_from_many_addresses_at_one_account_are_limited(): void
    {
        $user = $this->owner();
        for ($i = 1; $i <= 11; $i++) {
            $this->assertStringContainsString('do not match', $this->guess($user->email, "10.0.0.{$i}"));
        }
        $this->assertStringContainsString('Try again in 5 seconds', $this->guess($user->email, '10.0.0.200', 'password'));
        $this->assertGuest();

        // Only a pause: the right password works right after it.
        $this->travel(6)->seconds();
        $this->guess($user->email, '10.0.0.201', 'password');
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_pause_never_grows_beyond_a_minute_and_covers_unknown_addresses(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->assertStringContainsString('do not match', $this->guess('nobody@example.com', "10.0.1.{$i}"));
            $this->travel(61)->seconds();
        }
        $this->assertStringContainsString('do not match', $this->guess('nobody@example.com', '10.0.1.100'));
        $this->assertStringContainsString('Try again in 1 minute', $this->guess('nobody@example.com', '10.0.1.101'));
    }

    public function test_a_browser_that_signed_in_before_is_not_slowed_down_by_an_attack(): void
    {
        $user = $this->owner();
        $device = $this->withoutSession($this->signIn($user));
        for ($i = 1; $i <= 11; $i++) {
            $this->guess($user->email, "10.0.2.{$i}");
        }
        $this->assertStringContainsString('Too many failed', $this->guess($user->email, '10.0.2.99', 'password'));
        $this->assertGuest();

        // The cookie is for one account only.
        $this->assertStringContainsString('do not match', $this->guess('nobody@example.com', '10.0.2.100', 'password', $device));

        $this->guess($user->email, '10.0.2.101', 'password', $device);
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_unknown_address_takes_as_long_as_a_wrong_password(): void
    {
        $user = $this->owner();
        $costs = [];
        Hash::partialMock()->shouldReceive('check')->andReturnUsing(function ($value, $hash) use (&$costs) {
            $costs[] = password_get_info($hash)['options']['cost'];

            return password_verify($value, $hash);
        });

        $known = $this->guess($user->email, '10.0.3.1');
        $unknown = $this->guess('nobody@example.com', '10.0.3.2');

        $rounds = (int) config('hashing.bcrypt.rounds');
        $this->assertSame([$rounds, $rounds], $costs);
        $this->assertStringContainsString('do not match', $known);
        $this->assertStringContainsString('do not match', $unknown);
    }

    // ---- helpers ----

    private function protect(User $user): User
    {
        $twoFactor = app(TwoFactor::class);
        $twoFactor->start($user);
        $this->assertTrue($twoFactor->confirm($user, $this->code($user)));
        $this->recoveryCodes = $twoFactor->newRecoveryCodes($user->refresh());
        $this->travel(31)->seconds();

        return $user;
    }

    private function code(User $user): string
    {
        return app(Google2FA::class)->oathTotp($user->two_factor_secret, intdiv(now()->timestamp, 30));
    }

    private function passwordStep(User $user, string $password = 'password', bool $remember = false)
    {
        Auth::logout();

        return Livewire::test(Login::class)->set('email', $user->email)->set('password', $password)->set('remember', $remember)
            ->call('login')->assertHasNoErrors();
    }

    /** One try at the sign-in form from another address, through the real endpoint. */
    private function guess(string $email, string $ip, string $password = 'wrong', ?array $device = null): string
    {
        $device ??= ['session' => [], 'cookies' => []];
        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->callAction($device, '/login', ['email' => $email, 'password' => $password], 'login')->assertOk();

        return html_entity_decode((string) $response->json('components.0.effects.html'), ENT_QUOTES);
    }

    /** Somebody who may open Settings but is not an owner. */
    private function settingsManager(): User
    {
        $role = Role::create(['name' => 'Settings manager', 'permissions' => ['manage_settings']]);

        return User::factory()->create(['role_id' => $role->id]);
    }
}
