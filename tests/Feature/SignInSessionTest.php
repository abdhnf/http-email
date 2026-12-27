<?php

namespace Tests\Feature;

use App\Livewire\Account;
use App\Livewire\Auth\Login;
use App\Livewire\Users;
use App\Models\Contact;
use App\Models\Email;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\UsesDevices;
use Tests\TestCase;

class SignInSessionTest extends TestCase
{
    use RefreshDatabase, UsesDevices;

    // ---- how long a sign-in lasts ----

    public function test_keep_me_signed_in_is_off_by_default_and_sets_no_cookie(): void
    {
        Livewire::test(Login::class)->assertSet('remember', false);

        $device = $this->signIn($this->owner());
        $this->assertArrayNotHasKey(Auth::guard()->getRecallerName(), $device['cookies']);
    }

    public function test_a_session_ends_after_twelve_hours_even_while_the_page_keeps_polling(): void
    {
        $device = $this->signIn($this->owner());

        for ($minutes = 60; $minutes < 12 * 60; $minutes += 60) {
            $this->travel(1)->hours();
            $this->visit($device)->assertOk();
        }

        $this->travel(1)->hours();
        $this->visit($device)->assertRedirect('/login')->assertSessionHas('status', 'Your session has ended. Please sign in again.');
        $this->visit($device)->assertRedirect('/login');
    }

    public function test_keep_me_signed_in_works_for_fourteen_days_from_the_sign_in(): void
    {
        $device = $this->signIn($this->owner(), remember: true);

        // Every new session comes from the cookie and does not move the end.
        foreach ([1, 6, 6] as $days) {
            $this->travel($days)->days();
            $device = $this->withoutSession($device);
            $this->visit($device)->assertOk();
        }

        $open = $device;
        $this->travel(1)->days();
        $this->visit($open)->assertRedirect('/login');

        $closed = $this->withoutSession($device);
        $this->visit($closed)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_cookie_without_an_issue_date_is_refused(): void
    {
        $user = $this->owner();
        $device = $this->withoutSession($this->signIn($user, remember: true));
        $name = Auth::guard()->getRecallerName();
        $device['cookies'][$name] = implode('|', array_slice(explode('|', $device['cookies'][$name]), 0, 3));

        $this->visit($device)->assertRedirect('/login');
    }

    public function test_the_update_ends_every_existing_sign_in(): void
    {
        $user = $this->owner();
        $device = $this->withoutSession($this->signIn($user, remember: true));

        (require database_path('migrations/2026_12_27_000008_end_existing_sign_ins.php'))->up();

        $this->visit($device)->assertRedirect('/login');
    }

    // ---- changing the password ----

    public function test_changing_your_password_signs_out_other_devices_only(): void
    {
        $user = $this->owner();
        $laptop = $this->signIn($user, remember: true);
        $phone = $this->signIn($user, remember: true);
        $tablet = $this->signIn($user);
        foreach ([&$laptop, &$phone, &$tablet] as &$device) {
            $this->visit($device)->assertOk();
        }
        unset($device);

        $this->callAction($laptop, '/dashboard/account', ['current_password' => 'password', 'new_password' => 'a-better-password'], 'changePassword')->assertOk();
        $this->assertTrue(Hash::check('a-better-password', $user->fresh()->password));

        $this->visit($laptop)->assertOk();
        $this->visit($tablet)->assertRedirect('/login');
        $closedPhone = $this->withoutSession($phone);
        $this->visit($phone)->assertRedirect('/login');
        $this->visit($closedPhone)->assertRedirect('/login');

        $closedLaptop = $this->withoutSession($laptop);
        $this->visit($closedLaptop)->assertOk();
    }

    public function test_changing_your_own_password_on_the_users_page_keeps_you_signed_in(): void
    {
        $user = $this->owner();
        $here = $this->signIn($user, remember: true);
        $there = $this->signIn($user);

        $open = $this->callAction($here, '/dashboard/users', [], 'edit', [$user->id])->assertOk();
        $this->update($here, $open->json('components.0.snapshot'), ['form.password' => 'a-better-password'], 'save')->assertOk();
        $this->assertTrue(Hash::check('a-better-password', $user->fresh()->password));

        $this->visit($here)->assertOk();
        $closed = $this->withoutSession($here);
        $this->visit($closed)->assertOk();
        $this->visit($there)->assertRedirect('/login');
    }

    public function test_a_password_set_by_somebody_else_signs_the_user_out(): void
    {
        $user = $this->userWithRole('Viewer');
        $device = $this->signIn($user, remember: true);

        $this->useDevice(['session' => [], 'cookies' => []]);
        $this->actingAs($this->owner());
        Livewire::test(Users::class)->call('edit', $user->id)->set('form.password', 'set-by-the-owner')->call('save')->assertHasNoErrors();

        $closed = $this->withoutSession($device);
        $this->visit($device)->assertRedirect('/login');
        $this->visit($closed)->assertRedirect('/login');
    }

    public function test_sign_out_other_devices(): void
    {
        $user = $this->owner();
        $here = $this->signIn($user, remember: true);
        $there = $this->signIn($user, remember: true);

        $this->callAction($here, '/dashboard/account', ['devices_password' => 'wrong'], 'signOutOthers')->assertOk();
        $this->visit($there)->assertOk();

        $this->callAction($here, '/dashboard/account', ['devices_password' => 'password'], 'signOutOthers')->assertOk();
        $this->visit($here)->assertOk();
        $closed = $this->withoutSession($here);
        $this->visit($closed)->assertOk();

        $closed = $this->withoutSession($there);
        $this->visit($there)->assertRedirect('/login');
        $this->visit($closed)->assertRedirect('/login');
    }

    public function test_the_current_password_cannot_be_guessed_on_the_account_page(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));
        $page = Livewire::test(Account::class)->set('new_password', 'a-better-password');

        for ($i = 0; $i < 6; $i++) {
            $page->set('current_password', 'wrong')->call('changePassword')->assertHasErrors('current_password');
        }
        $page->set('current_password', 'password')->call('changePassword')->assertSee('Too many tries. Try again in 30 seconds.');

        $this->travel(31)->seconds();
        $page->call('changePassword')->assertHasNoErrors();
    }

    // ---- headers ----

    public function test_every_page_has_the_security_headers(): void
    {
        $this->owner();
        $token = Contact::create(['email' => 'reader@example.com'])->token;

        $this->assertHeaders($this->get('/login')->assertOk());
        $this->assertHeaders($this->get("/u/{$token}")->assertOk());
        $this->assertHeaders($this->get('/no-such-page')->assertNotFound());

        $this->actingAs(User::first());
        $email = Email::create(['from' => 'a@b.test', 'to' => ['c@d.test'], 'subject' => 'Hi', 'html' => '<p>x</p>', 'status' => 'sent']);
        foreach (['/dashboard', "/dashboard/emails/{$email->id}", "/dashboard/emails/{$email->id}/eml", '/dashboard/emails-export'] as $uri) {
            $this->assertHeaders($this->get($uri)->assertOk());
        }
    }

    private function assertHeaders($response): void
    {
        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
    }
}
