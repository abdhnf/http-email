<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Inbound\Telegram;
use App\MiniApp\AccountLinks;
use App\MiniApp\InitData;
use App\MiniApp\TrustedDevices;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\OpensMiniApp;
use Tests\TestCase;

class MiniAppSignInTest extends TestCase
{
    use OpensMiniApp, RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name' => 'Inbox', 'permissions' => ['view_inbox', 'view_dashboard']]);
        $this->member = User::factory()->create(['role_id' => $role->id]);
    }

    // ---- what Telegram signed ----

    public function test_a_connected_account_opens_the_inbox(): void
    {
        $this->connected($this->member);
        $phone = $this->newPhone();

        $this->assertOpened($this->launch($phone, $this->initData()));
        $this->visit($phone, '/miniapp/inbox')->assertOk()->assertSee('You are not in any mailbox yet');
        $this->assertSame('Nadia P & Q', $this->member->telegramAccount->name);
        $this->assertNotNull($this->member->telegramAccount->last_used_at);
    }

    public function test_anything_telegram_did_not_sign_is_refused(): void
    {
        $this->connected($this->member);
        $real = $this->initData();
        $hmacOnly = preg_replace('/&?signature=[^&]*/', '', $real);

        foreach ([
            'refused' => [
                str_replace('777', '778', $real),
                $real.'&user='.rawurlencode('{"id":778}'), // the same field twice
                $real.'&extra=1',
                preg_replace('/signature=[^&]*/', 'signature=AAAA', $real),
                $this->initData(botId: '9999'), // signed for another bot
                $this->initData(fields: ['user' => '{"id":"777"}']),
                'nonsense',
            ],
            'outdated' => [$hmacOnly],
            'outside' => [''],
        ] as $screen => $attempts) {
            foreach ($attempts as $attempt) {
                $phone = $this->newPhone();
                $this->assertScreen($screen, $this->launch($phone, $attempt));
                $this->visit($phone, '/miniapp/inbox')->assertRedirect(route('mini'));
            }
        }
    }

    public function test_a_hash_made_with_the_bot_token_does_not_sign_anybody_in(): void
    {
        $this->connected($this->member);
        $fields = ['auth_date' => (string) now()->timestamp, 'user' => '{"id":777,"first_name":"Nadia"}'];
        $check = "auth_date={$fields['auth_date']}\nuser={$fields['user']}";
        $hash = hash_hmac('sha256', $check, hash_hmac('sha256', $this->botToken, 'WebAppData', true));

        $phone = $this->newPhone();
        $this->assertScreen('outdated', $this->launch($phone, http_build_query($fields + ['hash' => $hash])));
        $this->assertScreen('refused', $this->launch($phone, http_build_query($fields + ['hash' => $hash, 'signature' => str_repeat('A', 86)])));
    }

    /** https://core.telegram.org/bots/webapps#validating-data-for-third-party-use */
    public function test_the_key_of_telegram_is_the_default(): void
    {
        $this->assertSame('e7bf03a2fa4602af4580703d88dda5bb59f32ed8b02a56c187fe7d34caed242d', (require config_path('mailroute.php'))['telegram_public_key']);
    }

    public function test_a_start_counts_once_and_only_for_five_minutes(): void
    {
        $this->connected($this->member);
        $data = $this->initData();
        $phone = $this->newPhone();
        $this->assertOpened($this->launch($phone, $data));

        // The same phone reloads; somebody else has a copy, also written down in another way.
        $this->assertOpened($this->launch($phone, $data));
        foreach ([$data, implode('&', array_reverse(explode('&', $data)))] as $copy) {
            $other = $this->newPhone();
            $this->assertScreen('expired', $this->launch($other, $copy));
        }

        $old = $this->newPhone();
        $this->assertScreen('expired', $this->launch($old, $this->initData(fields: ['auth_date' => (string) (now()->timestamp - InitData::MAX_AGE_SECONDS - 1)])));
        $this->assertScreen('expired', $this->launch($old, $this->initData(fields: ['auth_date' => (string) (now()->timestamp + 3600)])));
    }

    // ---- who gets in ----

    public function test_an_unknown_telegram_account_gets_nothing(): void
    {
        $this->connected($this->member);
        $phone = $this->newPhone();

        $this->assertScreen('unconnected', $this->launch($phone, $this->initData(888)));
        $this->visit($phone, '/miniapp/inbox')->assertRedirect(route('mini'));
    }

    public function test_the_account_has_to_be_allowed_to_see_the_inbox(): void
    {
        $this->connected($this->member);
        $phone = $this->newPhone();

        $this->member->update(['is_active' => false]);
        $this->assertScreen('inactive', $this->launch($phone, $this->initData()));

        $this->member->update(['is_active' => true, 'role_id' => Role::create(['name' => 'Keys', 'permissions' => ['manage_api_keys']])->id]);
        $this->assertScreen('no-access', $this->launch($phone, $this->initData()));

        $this->member->update(['role_id' => Role::owner()->id]);
        Setting::put('require_owner_two_factor', true);
        $this->assertScreen('two-step-missing', $this->launch($phone, $this->initData()));
        $this->assertGuest();
    }

    public function test_it_can_be_turned_off_while_it_is_open(): void
    {
        $this->connected($this->member);
        $phone = $this->newPhone();
        $this->launch($phone, $this->initData());

        Setting::put('mini_app_enabled', false);
        $this->visit($phone, '/miniapp/inbox')->assertRedirect(route('mini'));
        $this->visit($phone, '/miniapp')->assertOk()->assertSee('The Mini App is off');
    }

    public function test_access_ends_at_once(): void
    {
        $ends = [
            'disconnected' => fn () => app(AccountLinks::class)->disconnect($this->member),
            'another role' => fn () => $this->member->update(['role_id' => Role::create(['name' => 'Nothing', 'permissions' => []])->id]),
            'deactivated' => fn () => $this->member->update(['is_active' => false]),
            'signed out elsewhere' => fn () => $this->member->forceFill(['sign_in_generation' => 99])->save(),
            'another bot' => fn () => $this->useBot('5151:other', 'other_bot'),
        ];
        foreach ($ends as $name => $end) {
            TelegramAccount::query()->delete();
            $this->member->forceFill(['is_active' => true, 'sign_in_generation' => 0, 'role_id' => Role::where('name', 'Inbox')->value('id')])->save();
            $this->useBot($this->botToken, 'lumen_bot');
            $this->connected($this->member);
            $phone = $this->newPhone();
            $this->assertOpened($this->launch($phone, $this->initData()));
            $snapshot = $this->snapshot($this->visit($phone, '/miniapp/inbox')->assertOk()->getContent());

            $end();
            $this->member->refresh();
            $open = $phone;
            $this->update($open, $snapshot, [], '$refresh')->assertRedirect();
            $this->assertStringEndsWith('/miniapp', $this->visit($phone, '/miniapp/inbox')->headers->get('Location'), $name);
        }
    }

    public function test_two_telegram_accounts_on_one_phone_do_not_mix(): void
    {
        $other = User::factory()->create(['role_id' => $this->member->role_id]);
        $this->connected($this->member, 777);
        $this->connected($other, 888);
        $phone = $this->newPhone();

        $this->assertOpened($this->launch($phone, $this->initData(777)));
        $this->assertOpened($this->launch($phone, $this->initData(888)));
        $this->visit($phone, '/miniapp/inbox')->assertOk();
        $this->assertSame($other->id, Auth::id());

        // And an account nobody connected does not get what the one before had open.
        $this->assertScreen('unconnected', $this->launch($phone, $this->initData(999)));
        $this->visit($phone, '/miniapp/inbox')->assertRedirect(route('mini'));
    }

    // ---- the dashboard stays closed ----

    public function test_a_sign_in_from_telegram_does_not_open_the_dashboard(): void
    {
        $owner = $this->owner();
        $this->connected($owner);
        $browser = $this->signIn($owner);
        $this->confirmIdentity($browser);
        $account = $this->snapshot($this->visit($browser, '/dashboard/account')->assertOk()->getContent());

        $phone = $this->newPhone();
        $this->assertOpened($this->launch($phone, $this->initData()));
        foreach (['/dashboard', '/dashboard/settings', '/dashboard/users', '/dashboard/inbox', '/dashboard/account', '/dashboard/account/confirm', '/dashboard/docs'] as $page) {
            $this->assertSame(route('mini'), $this->visit($phone, $page)->headers->get('Location'), $page);
        }

        // Nor the actions of a dashboard page somebody copied.
        $this->update($phone, $account, ['new_password' => 'taken-over-now'], 'changePassword')->assertRedirect(route('mini'));
        $this->assertTrue(Auth::getProvider()->validateCredentials($owner->fresh(), ['password' => 'password']));
    }

    public function test_a_dashboard_sign_in_is_no_mini_app_session(): void
    {
        $this->connected($this->member);
        $browser = $this->signIn($this->member);

        $this->visit($browser, '/miniapp/inbox')->assertRedirect(route('mini'));
        $this->visit($browser, '/dashboard')->assertOk();
    }

    // ---- two-step verification ----

    public function test_the_code_is_asked_once_per_device(): void
    {
        $this->protect($this->member);
        $this->connected($this->member);
        $phone = $this->newPhone();

        $code = $this->launch($phone, $this->initData());
        $this->assertScreen('code', $code);
        $this->visit($phone, '/miniapp/inbox')->assertRedirect(route('mini'));

        $wrong = $this->update($phone, $code->json('components.0.snapshot'), ['code' => '000000'], 'verifyCode');
        $this->assertNull($wrong->json('components.0.effects.returns.0'));
        $done = $this->update($phone, $wrong->json('components.0.snapshot'), ['code' => $this->code($this->member)], 'verifyCode');
        $this->assertOpened($done);
        $token = $this->answer($done)['device'];
        $this->visit($phone, '/miniapp/inbox')->assertOk();

        // Later, with an empty session.
        $later = $this->newPhone();
        $this->assertOpened($this->launch($later, $this->initData(), $token));
        foreach ([null, 'guess', strtoupper($token)] as $bad) {
            $later = $this->newPhone();
            $this->assertScreen('code', $this->launch($later, $this->initData(), $bad));
        }

        $this->travel(31)->days();
        $later = $this->newPhone();
        $this->assertScreen('code', $this->launch($later, $this->initData(), $token));
    }

    public function test_a_remembered_device_is_forgotten_with_what_it_proved(): void
    {
        $forget = [
            'two-step set up again' => function () {
                app(TwoFactor::class)->remove($this->member);
                $this->travel(1)->minutes();
                $this->protect($this->member);
            },
            'other devices signed out' => function () {
                $browser = $this->signIn($this->member->fresh());
                $this->callAction($browser, '/login', ['code' => $this->code($this->member)], 'verifyCode')->assertOk();
                $this->confirmIdentity($browser);
                $this->callAction($browser, '/dashboard/account', [], 'signOutOthers')->assertOk();
            },
        ];
        $this->protect($this->member);
        $this->connected($this->member);
        foreach ($forget as $name => $act) {
            $token = app(TrustedDevices::class)->remember($this->member->fresh());
            $phone = $this->newPhone();
            $this->assertOpened($this->launch($phone, $this->initData(), $token));
            $this->travel(1)->minutes();
            $act();
            $phone = $this->newPhone();
            $this->assertNull($this->answer($this->launch($phone, $this->initData(), $token)), $name);
        }
    }

    public function test_the_first_step_in_telegram_does_not_count_on_the_sign_in_page_or_the_other_way_around(): void
    {
        $this->protect($this->member);
        $this->connected($this->member);

        $phone = $this->newPhone();
        $this->assertScreen('code', $this->launch($phone, $this->initData()));
        $this->visit($phone, '/login')->assertOk()->assertDontSee('Enter your code');

        $browser = $this->signIn($this->member);
        $this->visit($browser, '/login')->assertSee('Enter your code');
        $page = $this->snapshot($this->visit($browser, '/miniapp')->getContent());
        $this->assertScreen('expired', $this->update($browser, $page, ['code' => $this->code($this->member)], 'verifyCode'));
    }

    // ---- connecting ----

    public function test_an_account_is_connected_from_a_link(): void
    {
        Setting::put('default_from', 'mailroute <noreply@lumen.test>');
        $this->rule('default', ['main' => [1, 1]], ['is_default' => true]);
        $start = $this->linkFor($this->member);
        $phone = $this->newPhone();

        $ask = $this->launch($phone, $this->initData(fields: ['start_param' => $start]));
        $this->assertScreen('link', $ask);
        $html = $ask->json('components.0.effects.html');
        $this->assertStringContainsString(e($this->member->email), $html);
        $this->assertStringContainsString('@nadia_contoh', $html);
        $this->assertSame(0, TelegramAccount::count());

        $this->assertOpened($this->update($phone, $ask->json('components.0.snapshot'), [], 'connect'));
        $this->assertSame(777, $this->member->telegramAccount()->first()->telegram_user_id);
        $this->visit($phone, '/miniapp/inbox')->assertOk();
        $this->assertDatabaseHas('emails', ['subject' => 'A Telegram account was connected to your mailroute account']);

        // Telegram repeats the same start until the Mini App is closed.
        $this->assertOpened($this->launch($phone, $this->initData(fields: ['start_param' => $start])));
        $other = $this->newPhone();
        $this->assertScreen('link-expired', $this->launch($other, $this->initData(888, ['start_param' => $start])));
    }

    public function test_a_link_stops_working_when_it_is_old_replaced_or_wrong(): void
    {
        $open = function (string $start) {
            $phone = $this->newPhone();

            return $this->launch($phone, $this->initData(fields: ['start_param' => $start]));
        };
        $first = $this->linkFor($this->member);
        $second = $this->linkFor($this->member);
        $this->assertScreen('link-expired', $open($first));
        $this->assertScreen('link', $open($second));

        $other = $this->owner();
        $this->assertScreen('link-expired', $open(str_replace("link_{$this->member->id}_", "link_{$other->id}_", $second)));
        $this->assertScreen('link-expired', $open('link_'));

        $this->travel(AccountLinks::MINUTES + 1)->minutes();
        $this->assertScreen('link-expired', $open($second));
    }

    public function test_of_two_phones_with_the_same_link_one_connects(): void
    {
        $start = $this->linkFor($this->member);
        $pages = [];
        foreach ([777, 888] as $id) {
            $phones[$id] = $this->newPhone();
            $pages[$id] = $this->launch($phones[$id], $this->initData($id, ['start_param' => $start]))->json('components.0.snapshot');
        }

        $this->assertOpened($this->update($phones[777], $pages[777], [], 'connect'));
        $this->assertScreen('link-expired', $this->update($phones[888], $pages[888], [], 'connect'));
        $this->assertSame([777], TelegramAccount::pluck('telegram_user_id')->all());
    }

    public function test_a_telegram_account_stays_with_its_user(): void
    {
        $other = $this->owner();
        $this->connected($other);
        $phone = $this->newPhone();

        $page = $this->launch($phone, $this->initData(fields: ['start_param' => $this->linkFor($this->member)]));
        $this->assertScreen('taken', $page);
        $this->assertScreen('link-expired', $this->update($phone, $page->json('components.0.snapshot'), [], 'connect'));
        $this->assertSame($other->id, TelegramAccount::sole()->user_id);
    }

    public function test_connecting_still_asks_for_the_code(): void
    {
        $this->protect($this->member);
        $phone = $this->newPhone();
        $ask = $this->launch($phone, $this->initData(fields: ['start_param' => $this->linkFor($this->member)]));

        $this->assertScreen('code', $this->update($phone, $ask->json('components.0.snapshot'), [], 'connect'));
        $this->visit($phone, '/miniapp/inbox')->assertRedirect(route('mini'));
    }

    private function protect(User $user): User
    {
        $twoFactor = app(TwoFactor::class);
        $twoFactor->start($user);
        $this->assertTrue($twoFactor->confirm($user, $this->code($user->fresh())));
        $this->travel(1)->minutes(); // the same code does not work twice

        return $user->refresh();
    }

    private function code(User $user): string
    {
        return app(Google2FA::class)->oathTotp($user->fresh()->two_factor_secret, intdiv(now()->timestamp, 30));
    }
}
