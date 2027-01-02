<?php

namespace Tests\Feature;

use App\Jobs\NotifyInboundTelegramJob;
use App\Livewire\Mini\Inbox;
use App\Livewire\Mini\Mailboxes;
use App\Livewire\Mini\Members;
use App\Livewire\Mini\Thread;
use App\MiniApp\MiniApp;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\OpensMiniApp;
use Tests\Support\SendsInbound;
use Tests\TestCase;

/** Members of a mailbox, and links from a notification to its conversation. */
class MiniAppMailboxesTest extends TestCase
{
    use OpensMiniApp, RefreshDatabase, SendsInbound;

    private User $member;

    private Mailbox $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $this->userWith(['view_inbox']);
        $this->box = $this->mailbox('info@uns.test', $this->member);
    }

    private function userWith(array $permissions): User
    {
        return User::factory()->create(['role_id' => Role::create(['name' => 'R'.Role::count(), 'permissions' => $permissions])->id]);
    }

    private function signedIn(User $user): void
    {
        $this->connected($user);
        $this->actingAs($user)->withSession(['mini_app' => 777]);
    }

    public function test_a_manager_without_the_inbox_opens_mailboxes_and_nothing_else(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $manager = $this->userWith(['manage_mailboxes']);
        $this->connected($manager);
        $phone = $this->newPhone();
        // Also when the launch came from a notification.
        $this->assertSame(route('mini.mailboxes'), $this->answer($this->launch($phone, $this->initData(fields: ['start_param' => "t_{$email->thread->uuid}"])))['go']);

        $this->actingAs($manager)->withSession(['mini_app' => 777]);
        $this->get('/miniapp/mailboxes')->assertOk()->assertSee('info@uns.test')->assertSee($this->member->name)->assertDontSee($email->subject)->assertDontSee('data-mini-back', false);
        $this->get('/miniapp/inbox')->assertForbidden();
        $this->get("/miniapp/inbox/{$email->thread->uuid}")->assertForbidden();
    }

    public function test_a_manager_changes_who_can_open_a_mailbox(): void
    {
        $manager = $this->userWith(['manage_mailboxes']);
        $new = $this->userWith(['view_inbox']);
        $left = User::factory()->create(['is_active' => false]);
        $this->box->members()->attach($left, ['can_reply' => true]);
        $level = fn (User $u) => $this->box->members()->whereKey($u->id)->first()?->pivot->can_reply;

        $page = Livewire::actingAs($manager)->test(Members::class, ['mailbox' => $this->box->id])
            ->assertSee($new->email)->assertSee('role cannot open the inbox')->assertDontSee($left->email)
            ->set("access.{$new->id}", 'owner')->call('save')->assertHasErrors("access.{$new->id}");
        $this->assertNull($level($new));

        $page->set("access.{$new->id}", 'reply')->set("access.{$this->member->id}", 'none')->set('access.999999', 'read')
            ->call('save')->assertHasNoErrors()->assertDispatched('mini-leave');
        $this->assertTrue($level($new));
        $this->assertNull($level($this->member));
        // Not shown, so not changed by accident.
        $this->assertTrue($level($left));

        // Access that was taken away ends at once.
        Livewire::actingAs($this->member)->test(Inbox::class)->assertSee('You are not in any mailbox yet')->assertDontSee('Open Mailboxes');
        Livewire::actingAs($manager)->test(Mailboxes::class)->assertSee($new->name)->assertDontSee($this->member->name);
    }

    public function test_members_are_closed_to_everybody_else(): void
    {
        $this->signedIn($this->member);
        $this->get('/miniapp/mailboxes')->assertForbidden();
        $this->get("/miniapp/mailboxes/{$this->box->id}")->assertForbidden();
        $this->get('/miniapp/inbox')->assertOk()->assertDontSee('Manage mailboxes');
        Livewire::actingAs($this->member)->test(Members::class, ['mailbox' => $this->box->id])->assertForbidden();

        // Losing the right counts for a page that is open.
        $manager = $this->userWith(['manage_mailboxes']);
        $page = Livewire::actingAs($manager)->test(Members::class, ['mailbox' => $this->box->id])->set("access.{$manager->id}", 'reply');
        $manager->role->update(['permissions' => ['view_inbox']]);
        $manager->unsetRelation('role');
        $page->call('save')->assertForbidden();
        $this->assertFalse($this->box->hasMember($manager));
    }

    public function test_a_launch_from_a_notification_opens_its_conversation(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $this->connected($this->member);
        $phone = $this->newPhone();
        $go = fn (string $start) => $this->answer($this->launch($phone, $this->initData(fields: ['start_param' => $start])))['go'];

        $this->assertSame(route('mini.thread', $email->thread), $go("t_{$email->thread->uuid}"));
        // Again within the same session, and with things that are no conversation.
        $this->assertSame(route('mini.thread', $email->thread), $go("t_{$email->thread->uuid}"));
        foreach (['t_', 't_../../dashboard', 't_12', 'x'] as $start) {
            $this->assertSame(route('mini.inbox'), $go($start));
        }
    }

    public function test_the_answer_does_not_tell_whether_a_conversation_exists(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $stranger = $this->userWith(['view_inbox']);
        $this->signedIn($stranger);

        $there = $this->get("/miniapp/inbox/{$email->thread->uuid}")->assertNotFound()->assertSee('You cannot open this conversation')->assertSee('/miniapp/inbox"', false);
        $gone = $this->get('/miniapp/inbox/'.Str::uuid())->assertNotFound();
        // From the body on: the head lists scripts that differ between two requests of one test.
        $this->assertSame(strstr($gone->getContent(), '<body'), strstr($there->getContent(), '<body'));
    }

    public function test_notifications_link_to_both_places_while_the_mini_app_works(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->box->update(['telegram_chat_id' => '-1001']);
        $email = $this->received($this->fixture('sederhana'));
        $html = function () use ($email) {
            app()->call([new NotifyInboundTelegramJob($email->id), 'handle']);
            $sent = Http::recorded()->last()[0];

            return $sent['rich_message']['html'] ?? $sent['text'];
        };
        $mini = 'href="https://t.me/lumen_bot?startapp=t_'.$email->thread->uuid.'"';
        $web = 'href="'.route('inbox.show', $email->thread).'"';

        foreach ([true, false] as $content) {
            $this->box->update(['telegram_content' => $content]);
            $message = $html();
            $this->assertStringContainsString($mini, $message);
            $this->assertStringContainsString($web, $message);
        }

        // Without a Main Mini App at @BotFather the link would open nothing.
        Setting::put('mini_app_bot', ['main' => false] + Setting::get('mini_app_bot'));
        $this->assertStringNotContainsString('startapp', $html());
        Setting::put('mini_app_bot', ['main' => true] + Setting::get('mini_app_bot'));
        Setting::put('mini_app_enabled', false);
        $this->assertStringNotContainsString('startapp', $message = $html());
        $this->assertStringContainsString($web, $message);
        $this->assertNull(app(MiniApp::class)->threadLink($email->thread));
    }

    public function test_the_list_beside_a_conversation_keeps_its_folder(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $email->update(['is_starred' => true]);
        $this->signedIn($this->member);

        $this->get('/miniapp/inbox?folder=starred')->assertOk()->assertSee("/miniapp/inbox/{$email->thread->uuid}?folder=starred", false);
        // Loaded by the browser only where it is visible.
        $this->get("/miniapp/inbox/{$email->thread->uuid}?folder=starred")->assertOk()->assertSee('Loading conversations');
        Livewire::test(Inbox::class, ['aside' => true])->assertSee($email->subject)->assertDontSee('Choose a conversation');
        Livewire::test(Thread::class, ['thread' => $email->thread->uuid])->assertDontSee('Loading conversations');
    }
}
