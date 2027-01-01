<?php

namespace Tests\Feature;

use App\Inbound\Telegram;
use App\Jobs\NotifyInboundTelegramJob;
use App\Livewire\Mailboxes;
use App\Livewire\Settings;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class TelegramTopicsTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private const GROUP = '-1001';

    /** Answers as Telegram: every message is taken, unless a test says otherwise. */
    private ?Closure $answer = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn (Request $r) => ($this->answer ? ($this->answer)($r) : null) ?? Http::response(['ok' => true, 'result' => ['message_id' => 1]]));
        Telegram::storeToken('123:abc');
    }

    private function refuse(string $description, int $status = 400, array $parameters = []): Closure
    {
        return fn () => Http::response(['ok' => false, 'description' => $description] + ($parameters ? ['parameters' => $parameters] : []), $status);
    }

    /** @return list<array{0: string, 1: array<string, mixed>}> method and data of every request */
    private function requests(): array
    {
        return Http::recorded()->map(fn ($pair) => [basename($pair[0]->url()), $pair[0]->data()])->values()->all();
    }

    private function mail(string $to): void
    {
        $this->received($this->fixture('sederhana'), $to);
    }

    public function test_mailboxes_in_one_group_use_their_own_topics(): void
    {
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP, 'telegram_topic_id' => 11]);
        $this->mailbox('sales@uns.test', attrs: ['telegram_chat_id' => self::GROUP, 'telegram_topic_id' => 22]);

        $this->mail('info@uns.test');
        $this->mail('sales@uns.test');

        $sent = array_column($this->requests(), 1);
        $this->assertSame([[self::GROUP, 11], [self::GROUP, 22]], array_map(fn ($d) => [$d['chat_id'], $d['message_thread_id']], $sent));
        $this->assertStringContainsString('info@uns.test', $sent[0]['rich_message']['html']);
        $this->assertStringContainsString('sales@uns.test', $sent[1]['rich_message']['html']);
    }

    public function test_without_a_topic_the_parameter_is_left_out(): void
    {
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP]);
        $this->mail('info@uns.test');

        $this->assertCount(1, $this->requests());
        $this->assertArrayNotHasKey('message_thread_id', $this->requests()[0][1]);
    }

    public function test_a_deleted_topic_falls_back_to_general_once(): void
    {
        Log::spy();
        $this->answer = fn (Request $r) => isset($r['message_thread_id']) ? $this->refuse('Bad Request: message thread not found')() : null;
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP, 'telegram_topic_id' => 11]);

        $this->mail('info@uns.test');

        $sent = array_column($this->requests(), 1);
        $this->assertSame([11, null], array_map(fn ($d) => $d['message_thread_id'] ?? null, $sent));
        $this->assertSame($sent[0]['rich_message'], $sent[1]['rich_message']);
        $this->assertSame(11, $box->fresh()->telegram_topic_id);
        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_contains($m, 'sending to General'))->once();
    }

    public function test_other_errors_are_retried_and_not_moved_to_general(): void
    {
        $this->answer = $this->refuse('Bad Gateway', 502);
        $email = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP, 'telegram_topic_id' => 11]);
        $this->mail('info@uns.test');
        $this->assertCount(1, $this->requests());

        $job = (new NotifyInboundTelegramJob($email->inboundEmails()->sole()->id))->withFakeQueueInteractions();
        $job->handle(app(Telegram::class));
        $job->assertReleased(30);
    }

    public function test_the_form_saves_and_checks_the_topic(): void
    {
        $this->actingAs($this->owner());
        $box = $this->mailbox('info@uns.test');

        $form = Livewire::test(Mailboxes::class)->call('edit', $box->id)
            ->set('telegram_topic_id', '5')->call('save')->assertHasErrors(['telegram_chat_id' => 'required_with'])
            ->set('telegram_chat_id', self::GROUP);
        foreach (['0', '1', '-4', '2.5', 'abc', '99999999999'] as $bad) {
            $form->set('telegram_topic_id', $bad)->call('save')->assertHasErrors('telegram_topic_id');
        }
        $form->set('telegram_topic_id', '5')->call('save')->assertHasNoErrors();
        $this->assertSame([self::GROUP, 5], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);

        Livewire::test(Mailboxes::class)->call('edit', $box->id)->assertSet('telegram_topic_id', '5')
            ->set('telegram_topic_id', '')->call('save')->assertHasNoErrors();
        $this->assertNull($box->fresh()->telegram_topic_id);
    }

    public function test_another_chat_clears_the_topic(): void
    {
        $this->actingAs($this->owner());
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP, 'telegram_topic_id' => 5]);
        $edit = fn () => Livewire::test(Mailboxes::class)->call('edit', $box->id);

        $edit()->call('save')->assertHasNoErrors();
        $this->assertSame(5, $box->fresh()->telegram_topic_id, 'unchanged chat keeps the topic');

        $edit()->set('telegram_chat_id', '-2002')->assertSet('telegram_topic_id', '')->call('save')->assertHasNoErrors();
        $this->assertSame(['-2002', null], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);

        // The same number again, typed for the new group, and both fields sent at once.
        $box->update(['telegram_topic_id' => 5]);
        $edit()->set('telegram_chat_id', '-3003')->set('telegram_topic_id', '5')->call('save')->assertHasNoErrors();
        $this->assertSame(['-3003', 5], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);
        $edit()->set(['telegram_topic_id' => '7', 'telegram_chat_id' => '-4004'])->call('save')->assertHasNoErrors();
        $this->assertSame(['-4004', 7], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);

        $edit()->set('telegram_chat_id', '')->call('save')->assertHasNoErrors();
        $this->assertSame([null, null], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);
    }

    public function test_create_topic_saves_the_id_and_never_makes_a_second_one(): void
    {
        $this->actingAs($this->owner());
        $this->answer = fn () => Http::response(['ok' => true, 'result' => ['message_thread_id' => 77, 'name' => 'x']]);
        $box = $this->mailbox('info@uns.test');

        Livewire::test(Mailboxes::class)->call('edit', $box->id)->set('telegram_chat_id', self::GROUP)
            ->call('createTopic')->assertHasNoErrors()->assertSet('telegram_topic_id', '77')
            ->assertSee('Topic info@uns.test created and saved.')->assertDontSee('Create topic')
            ->call('createTopic')->assertSee('already has a topic');

        $this->assertSame([['createForumTopic', ['chat_id' => self::GROUP, 'name' => 'info@uns.test']]], $this->requests());
        $this->assertSame([self::GROUP, 77], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);
    }

    public function test_create_topic_for_a_new_mailbox(): void
    {
        $this->actingAs($this->owner());
        $this->answer = fn () => Http::response(['ok' => true, 'result' => ['message_thread_id' => 78]]);
        $long = str_repeat('a', 60).'@'.str_repeat('b', 60).'.contoh.test';

        $form = Livewire::test(Mailboxes::class)->call('create')
            ->call('createTopic')->assertHasErrors(['address', 'telegram_chat_id'])
            ->set('address', $long)->set('telegram_chat_id', self::GROUP)
            ->call('createTopic')->assertHasNoErrors()->assertSee('Add the mailbox to keep it');
        $this->assertSame(0, Mailbox::count());
        $this->assertSame(128, mb_strlen($this->requests()[0][1]['name']));

        $form->call('save')->assertHasNoErrors();
        $this->assertSame(78, Mailbox::sole()->telegram_topic_id);
    }

    /** @return array<string, array{0: string, 1: int, 2: string, 3?: array<string, mixed>}> */
    public static function refusals(): array
    {
        return [
            'topics off' => ['Bad Request: the chat is not a forum', 400, 'Topics are off in this group'],
            'no right' => ['Bad Request: not enough rights to create a topic', 400, 'Make it an admin of the group'],
            'unknown chat' => ['Bad Request: chat not found', 400, 'cannot find this chat'],
            'upgraded' => ['Bad Request: group chat was upgraded to a supergroup chat', 400, 'has a new ID: -100555', ['migrate_to_chat_id' => -100555]],
            'bad token' => ['Unauthorized', 401, 'does not know this bot token'],
            'something else' => ['Bad Request: SOMETHING_NEW for 123:abc', 400, 'Telegram refused: Bad Request: SOMETHING_NEW for [token]'],
        ];
    }

    #[DataProvider('refusals')]
    public function test_a_refused_topic_says_why_and_changes_nothing(string $description, int $status, string $message, array $parameters = []): void
    {
        $this->actingAs($this->owner());
        $this->answer = $this->refuse($description, $status, $parameters);
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '-9']);

        Livewire::test(Mailboxes::class)->call('edit', $box->id)->set('telegram_chat_id', self::GROUP)
            ->call('createTopic')->assertSee($message)->assertDontSee('123:abc')->assertSet('telegram_topic_id', '');
        $this->assertSame(['-9', null], [$box->fresh()->telegram_chat_id, $box->fresh()->telegram_topic_id]);
    }

    public function test_the_token_stays_out_of_the_log_and_the_page_when_telegram_is_unreachable(): void
    {
        Log::spy();
        $this->actingAs($this->owner());
        $this->answer = Http::failedConnection('cURL error for https://api.telegram.org/bot123:abc/createForumTopic');
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP]);

        Livewire::test(Mailboxes::class)->call('edit', $box->id)
            ->call('createTopic')->assertSee('the topic may be there already')->assertDontSee('123:abc')
            ->call('testTelegram')->assertSee('could not be reached')->assertDontSee('123:abc');
        Log::shouldHaveReceived('warning')->withArgs(fn (...$args) => ! str_contains(json_encode($args), '123:abc'))->twice();
    }

    public function test_a_test_message_goes_to_the_topic_in_the_form_without_mail_content(): void
    {
        $this->actingAs($this->owner());
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP, 'telegram_topic_id' => 5]);
        $this->mail('info@uns.test');

        $form = Livewire::test(Mailboxes::class)->call('edit', $box->id)->set('telegram_topic_id', '6')
            ->call('testTelegram')->assertSee('Test message sent');
        [$method, $data] = $this->requests()[1];
        $this->assertSame(['sendMessage', self::GROUP, 6], [$method, $data['chat_id'], $data['message_thread_id']]);
        $this->assertSame("<b>Test message</b>\nNew mail for info@uns.test is announced here.", $data['text']);
        $this->assertSame(5, $box->fresh()->telegram_topic_id, 'a test saves nothing');

        $this->answer = $this->refuse('Bad Request: message thread not found');
        $form->call('testTelegram')->assertSee('This topic does not exist in the group')->assertDontSee('Test message sent');
        $this->assertCount(3, $this->requests());
    }

    public function test_settings_tests_the_chat_with_the_token_in_the_form(): void
    {
        $this->actingAs($this->owner());
        Livewire::test(Settings::class)->call('testAlertChat')->assertHasErrors(['alert_telegram_chat_id' => 'required'])
            ->set('alert_telegram_chat_id', self::GROUP)->call('testAlertChat')->assertHasNoErrors()->assertSee('Test message sent')
            ->set('telegram_bot_token', '999:new')->call('testAlertChat')->assertHasNoErrors();

        $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertSame(['https://api.telegram.org/bot123:abc/sendMessage', 'https://api.telegram.org/bot999:new/sendMessage'], $urls);
        $this->assertArrayNotHasKey('message_thread_id', $this->requests()[0][1]);
        $this->assertNull(Setting::get('alert_telegram_chat_id'));
        $this->assertSame('123', app(Telegram::class)->botId());

        Telegram::storeToken(null);
        Livewire::test(Settings::class)->set('alert_telegram_chat_id', self::GROUP)->call('testAlertChat')->assertHasErrors('telegram_bot_token');
        $this->assertCount(2, $this->requests());
    }

    public function test_the_bot_cannot_be_its_own_chat(): void
    {
        $this->actingAs($this->owner());
        $box = $this->mailbox('info@uns.test');

        $form = Livewire::test(Mailboxes::class)->call('edit', $box->id)->set('telegram_chat_id', '123');
        foreach (['save', 'createTopic', 'testTelegram'] as $action) {
            $form->call($action)->assertHasErrors('telegram_chat_id')->assertSee('the ID of the bot itself');
        }
        Livewire::test(Settings::class)->set('alert_telegram_chat_id', ' 123 ')
            ->call('saveInbox')->assertHasErrors('alert_telegram_chat_id')->call('testAlertChat')->assertHasErrors('alert_telegram_chat_id')
            // The new token decides, not the saved one.
            ->set('telegram_bot_token', '456:def')->call('testAlertChat')->assertHasNoErrors()
            ->set('alert_telegram_chat_id', '456')->call('saveInbox')->assertHasErrors('alert_telegram_chat_id');

        $this->assertNull($box->fresh()->telegram_chat_id);
        $this->assertNull(Setting::get('alert_telegram_chat_id'));
        $this->assertCount(1, $this->requests());
    }

    public function test_the_new_actions_need_the_permission_of_their_page(): void
    {
        $role = Role::create(['name' => 'Pengelola', 'permissions' => ['manage_mailboxes', 'manage_settings']]);
        $this->actingAs($user = User::factory()->create(['role_id' => $role->id]));
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => self::GROUP]);
        $mailboxes = fn () => Livewire::test(Mailboxes::class)->call('edit', $box->id);
        $pages = [[$mailboxes(), 'createTopic'], [$mailboxes(), 'testTelegram'], [Livewire::test(Settings::class)->set('alert_telegram_chat_id', self::GROUP), 'testAlertChat']];

        // Taken away while the pages are open.
        $role->update(['permissions' => ['view_inbox']]);
        $this->actingAs($user->fresh());
        foreach ($pages as [$page, $action]) {
            $page->call($action)->assertForbidden();
        }
        Livewire::test(Mailboxes::class)->assertForbidden();
        $this->assertSame([], $this->requests());
    }
}
