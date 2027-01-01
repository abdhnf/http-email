<?php

namespace Tests\Feature;

use App\Livewire\Account;
use App\Livewire\Mini\Inbox;
use App\Livewire\Mini\Thread;
use App\Livewire\Settings;
use App\Livewire\Users;
use App\MiniApp\MiniApp;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TelegramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\OpensMiniApp;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class MiniAppInboxTest extends TestCase
{
    use OpensMiniApp, RefreshDatabase, SendsInbound;

    private User $member;

    private Mailbox $box;

    private InboundEmail $email;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name' => 'Inbox', 'permissions' => ['view_inbox']]);
        $this->member = User::factory()->create(['role_id' => $role->id]);
        $this->box = $this->mailbox('info@uns.test', $this->member);
        $this->email = $this->received($this->fixture('lengkap'));
        $this->connected($this->member);
    }

    private function phoneOf(int $telegramId = 777): array
    {
        $phone = $this->newPhone();
        $this->assertOpened($this->launch($phone, $this->initData($telegramId)));

        return $phone;
    }

    private function threadUrl(): string
    {
        return "/miniapp/inbox/{$this->email->thread->uuid}";
    }

    public function test_a_member_lists_and_reads(): void
    {
        $phone = $this->phoneOf();
        $this->visit($phone, '/miniapp/inbox')->assertOk()->assertSee('Résumé dan foto')->assertDontSee('/dashboard/');
        $this->visit($phone, $this->threadUrl())->assertOk()->assertSee('Résumé dan foto')->assertDontSee('/dashboard/')
            ->assertSee('sandbox="allow-popups allow-popups-to-escape-sandbox"', false);
        $this->assertTrue($this->email->fresh()->is_read);
    }

    public function test_an_owner_who_is_not_a_member_sees_no_mail(): void
    {
        $this->connected($this->owner(), 888);
        $phone = $this->phoneOf(888);

        $this->visit($phone, '/miniapp/inbox')->assertOk()->assertSee('You are not in any mailbox yet')->assertDontSee('Résumé');
        $this->visit($phone, $this->threadUrl())->assertNotFound();
        $this->visit($phone, '/miniapp/inbox/'.fake()->uuid())->assertNotFound();
    }

    public function test_losing_membership_closes_a_conversation_that_is_open(): void
    {
        $phone = $this->phoneOf();
        $snapshot = $this->snapshot($this->visit($phone, $this->threadUrl())->getContent());
        $this->box->members()->detach($this->member);

        $this->update($phone, $snapshot, [], '$refresh')->assertNotFound();
        $this->visit($phone, $this->threadUrl())->assertNotFound();
    }

    public function test_folder_search_and_mailbox_filter_work(): void
    {
        $this->mailbox('akademik@uns.test', $this->member);
        $this->actingAs($this->member);

        Livewire::test(Inbox::class)->assertSee('Résumé dan foto')
            ->set('search', 'tidak ada')->assertSee('No mail matches your search')
            ->set('search', 'foto')->assertSee('Résumé dan foto')
            ->set('mailbox', (string) Mailbox::where('address', 'akademik@uns.test')->value('id'))->assertDontSee('Résumé dan foto');
        $this->email->update(['trashed_at' => now()]);
        Livewire::test(Inbox::class)->assertDontSee('Résumé dan foto')->set('folder', 'trash')->assertSee('Résumé dan foto');
    }

    // ---- attachments ----

    public function test_an_attachment_opens_without_a_session_but_not_without_rights(): void
    {
        $this->actingAs($this->member);
        $file = $this->email->attachments[1];
        $url = Livewire::test(Thread::class, ['thread' => $this->email->thread->uuid])->instance()->fileUrl($this->email->id, $file->id);
        $this->assertStringStartsWith('http://localhost/miniapp/files/', $url);
        $path = substr($url, strlen('http://localhost'));
        $phone = $this->newPhone();

        $response = $this->visit($phone, $path)->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->visit($phone, preg_replace('/signature=\w{4}/', 'signature=0000', $path))->assertForbidden();
        $this->visit($phone, str_replace("/files/{$this->member->id}/", "/files/{$this->owner()->id}/", $path))->assertForbidden();

        $this->box->members()->detach($this->member);
        $this->visit($phone, $path)->assertNotFound();
        $this->box->members()->attach($this->member);
        $this->visit($phone, $path)->assertOk();
        TelegramAccount::query()->delete();
        $this->visit($phone, $path)->assertNotFound();

        $this->connected($this->member);
        $this->travel(6)->minutes();
        $this->visit($phone, $path)->assertForbidden();
    }

    public function test_no_address_is_made_for_a_file_of_another_mailbox(): void
    {
        $this->mailbox('rahasia@uns.test');
        $other = $this->received($this->fixture('lengkap'), 'rahasia@uns.test');
        $this->actingAs($this->member);

        Livewire::test(Thread::class, ['thread' => $this->email->thread->uuid])->call('fileUrl', $other->id, $other->attachments[0]->id)->assertNotFound();
    }

    // ---- the dashboard side ----

    public function test_your_account_connects_and_disconnects(): void
    {
        TelegramAccount::query()->delete();
        $this->actingAs($this->member);
        $page = Livewire::test(Account::class)->assertSee('Connect Telegram')->call('connectTelegram');
        $this->assertStringStartsWith('https://t.me/lumen_bot?startapp=link_', $page->get('telegramLink'));
        $page->assertSee('QR code that opens the Mini App');

        $this->connected($this->member);
        $page->call('$refresh')->assertSet('telegramLink', null)->assertSee('Connected')->assertSee('Nadia')
            ->call('disconnectTelegram')->assertSee('Connect Telegram');
        $this->assertSame(0, TelegramAccount::count());
    }

    public function test_your_account_offers_nothing_while_it_is_off_or_without_the_inbox(): void
    {
        TelegramAccount::query()->delete();
        $this->actingAs($this->owner());
        Setting::put('mini_app_enabled', false);
        Livewire::test(Account::class)->assertDontSee('Connect Telegram')->call('connectTelegram')->assertForbidden();

        Setting::put('mini_app_enabled', true);
        $this->actingAs(User::factory()->create(['role_id' => Role::create(['name' => 'Keys', 'permissions' => ['manage_api_keys']])->id]));
        Livewire::test(Account::class)->assertDontSee('Connect Telegram')->call('connectTelegram')->assertForbidden();
    }

    public function test_an_admin_who_recovers_an_account_removes_its_telegram(): void
    {
        $this->actingAs($this->owner());
        $edit = fn (array $form) => Livewire::test(Users::class)->call('edit', $this->member->id)
            ->set('form.name', $form['name'] ?? $this->member->name)->set('form.email', $form['email'] ?? $this->member->email)->set('form.password', $form['password'] ?? '')
            ->call('save')->assertHasNoErrors();

        $edit(['name' => 'New name']);
        $this->assertSame(1, TelegramAccount::count());
        $edit(['password' => 'a-new-password']);
        $this->assertSame(0, TelegramAccount::count());

        $this->connected($this->member);
        $edit(['email' => 'somebody-else@uns.test']);
        $this->assertSame(0, TelegramAccount::count());
    }

    public function test_only_an_owner_turns_it_on_and_telegram_has_to_know_the_bot(): void
    {
        Setting::put('mini_app_enabled', false);
        Setting::put('mini_app_bot', null);
        $admin = User::factory()->create(['role_id' => Role::create(['name' => 'Settings', 'permissions' => ['manage_settings']])->id]);
        $this->actingAs($admin);
        Livewire::test(Settings::class)->assertDontSee('Telegram Mini App')->set('mini_app_enabled', true)->call('saveMiniApp')->assertForbidden();

        $this->actingAs($this->owner());
        Http::fake(['api.telegram.org/*' => Http::sequence()
            ->push(['ok' => false, 'description' => 'Unauthorized'], 401)
            ->push(['ok' => true, 'result' => ['id' => 4242, 'username' => 'lumen_bot', 'has_main_web_app' => false]])
            ->push(['ok' => true, 'result' => ['id' => 4242, 'username' => 'lumen_bot', 'has_main_web_app' => true]])]);
        $page = Livewire::test(Settings::class)->set('mini_app_enabled', true)->call('saveMiniApp')->assertHasErrors('mini_app_enabled');
        $this->assertFalse(app(MiniApp::class)->enabled());

        $page->call('saveMiniApp')->assertHasNoErrors()->assertSee('had no Main Mini App yet');
        $this->assertTrue(app(MiniApp::class)->available());
        $page->call('saveMiniApp')->assertDontSee('had no Main Mini App yet')->assertSee('http://localhost/miniapp');
    }

    /** Somebody who may change the bot token must not become everybody who opens their bot. */
    public function test_a_different_bot_opens_no_existing_connection(): void
    {
        $this->actingAs($this->owner());
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['id' => 5151, 'username' => 'other_bot', 'has_main_web_app' => true]])]);
        Livewire::test(Settings::class)->set('telegram_bot_token', '5151:other')->call('saveInbox')->assertHasNoErrors();
        $this->assertSame('other_bot', app(MiniApp::class)->botUsername());

        $phone = $this->newPhone();
        $this->assertScreen('unconnected', $this->launch($phone, $this->initData(botId: '5151')));
        $this->actingAs($this->member);
        Livewire::test(Account::class)->assertSee('through a bot that is no longer used here')->assertSee('Connect Telegram');
    }
}
