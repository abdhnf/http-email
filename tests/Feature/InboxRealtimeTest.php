<?php

namespace Tests\Feature;

use App\Events\InboxMailReceived;
use App\Livewire\Inbox\Index;
use App\Livewire\Inbox\Unread;
use App\Models\InboundEmail;
use App\Models\MailThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboxRealtimeTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private function turnOn(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
    }

    public function test_new_mail_is_announced_to_the_members_of_the_mailbox_only(): void
    {
        $this->turnOn();
        Event::fake([InboxMailReceived::class]);
        $member = $this->owner();
        $inactive = $this->owner(['is_active' => false]);
        $outsider = $this->owner();
        $this->mailbox('info@uns.test', $member)->members()->attach($inactive);

        $this->deliver($this->fixture('sederhana'))->assertSuccessful();

        $email = InboundEmail::sole();
        Event::assertDispatchedTimes(InboxMailReceived::class, 1);
        Event::assertDispatched(InboxMailReceived::class, function (InboxMailReceived $event) use ($member, $outsider, $email) {
            $channels = array_map(fn ($c) => $c->name, $event->broadcastOn());
            $data = $event->broadcastWith();
            $this->assertSame(["private-inbox.{$member->id}"], $channels);
            $this->assertNotContains("private-inbox.{$outsider->id}", $channels);
            $this->assertSame("/dashboard/inbox/{$email->thread->uuid}", $data['url']);
            $this->assertSame(['id', 'thread', 'url', 'from', 'subject', 'mailbox'], array_keys($data));

            return true;
        });
    }

    public function test_nothing_is_announced_when_reverb_is_off(): void
    {
        Event::fake([InboxMailReceived::class]);
        $this->mailbox('info@uns.test', $this->owner());

        $this->deliver($this->fixture('sederhana'))->assertSuccessful();

        Event::assertNotDispatched(InboxMailReceived::class);
    }

    public function test_mail_is_still_received_when_the_websocket_server_is_down(): void
    {
        $this->turnOn();
        config(['broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false]]);
        $this->mailbox('info@uns.test', $this->owner());

        $this->deliver($this->fixture('sederhana'))->assertSuccessful();

        $email = InboundEmail::sole();
        $this->assertNotNull($email->thread_id);
        $this->assertNull($email->parse_error);
    }

    public function test_a_user_can_only_listen_to_their_own_channel(): void
    {
        $this->turnOn();
        // The routes were registered for the broadcaster of the test environment.
        require base_path('routes/channels.php');
        $user = $this->owner();
        $other = $this->owner();
        $listen = fn (int $id) => $this->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-inbox.{$id}"]);

        $listen($user->id)->assertForbidden();
        $this->actingAs($user);
        $listen($user->id)->assertOk()->assertJsonStructure(['auth']);
        $listen($other->id)->assertForbidden();
    }

    public function test_the_connection_details_are_on_the_page_only_when_it_is_on(): void
    {
        $this->actingAs($this->owner());
        $this->get('/dashboard/inbox')->assertOk()->assertDontSee('name="realtime"', false);

        $this->turnOn();
        $this->get('/dashboard/inbox')->assertOk()->assertSee('name="realtime"', false)->assertSee('test-key')->assertDontSee('test-secret');
    }

    public function test_the_unread_count_follows_new_and_read_mail(): void
    {
        $member = $this->owner();
        $this->mailbox('info@uns.test', $member);
        $this->actingAs($member);
        $badge = Livewire::test(Unread::class)->assertViewHas('count', 0);

        $this->deliver($this->fixture('sederhana'));
        $badge->dispatch('inbox-mail')->assertViewHas('count', 1);
        Livewire::test(Index::class)->dispatch('inbox-mail')->assertSee(InboundEmail::sole()->subject);

        $this->get('/dashboard/inbox/'.MailThread::sole()->uuid)->assertOk();
        $badge->dispatch('inbox-read')->assertViewHas('count', 0);

        $this->actingAs($this->owner());
        Livewire::test(Unread::class)->assertViewHas('count', 0);
    }

    public function test_old_numbered_links_lead_to_the_uuid_for_members_only(): void
    {
        $member = $this->owner();
        $this->mailbox('info@uns.test', $member);
        $this->deliver($this->fixture('sederhana'));
        $thread = MailThread::sole();

        $this->actingAs($member)->get("/dashboard/inbox/{$thread->id}")->assertRedirect("/dashboard/inbox/{$thread->uuid}");
        $this->actingAs($this->owner())->get("/dashboard/inbox/{$thread->id}")->assertNotFound();
        $this->get("/dashboard/inbox/{$thread->uuid}")->assertNotFound();
        $this->get('/dashboard/inbox/99999999999999999999999')->assertNotFound();
    }
}
