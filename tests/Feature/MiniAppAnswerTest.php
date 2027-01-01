<?php

namespace Tests\Feature;

use App\Jobs\SendEmailJob;
use App\Livewire\Mini\Thread;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\OpensMiniApp;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class MiniAppAnswerTest extends TestCase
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
        Queue::fake();
    }

    private function page(): Testable
    {
        $this->actingAs($this->member);

        return Livewire::test(Thread::class, ['thread' => $this->email->thread->uuid]);
    }

    public function test_a_reply_leaves_from_the_mailbox_and_joins_the_conversation(): void
    {
        $page = $this->page()->assertSee('Reply')
            ->call('compose', $this->email->id, 'reply')->assertSee('Send reply')->assertSee('From '.$this->box->sender())
            ->call('send')->assertHasErrors('body')
            ->set('body', '<p>Terima kasih</p>')
            ->set('files', [UploadedFile::fake()->createWithContent('jadwal.txt', 'isi')])
            ->call('send')->assertHasNoErrors()
            ->assertSet('composeFor', null)->assertSee('jadwal.txt')->assertDontSee('Send reply');

        $sent = Email::sole();
        $this->assertSame($this->email->thread_id, $sent->thread_id);
        $this->assertSame($this->box->id, $sent->mailbox_id);
        $this->assertSame($this->member->id, $sent->sent_by_user_id);
        $this->assertStringContainsString('info@uns.test', $sent->from);
        $this->assertContains($sent->id, $page->get('open'));
        Queue::assertPushed(SendEmailJob::class, 1);
    }

    public function test_a_forward_takes_the_original_attachments_along(): void
    {
        $this->page()->call('compose', $this->email->id, 'forward')->assertSee('Forward email')->assertSet('to', '')
            ->set('to', 'rekan@uns.test')->call('send')->assertHasNoErrors();

        $this->assertSame(['rekan@uns.test'], Email::sole()->to);
        $this->assertGreaterThanOrEqual(1, Email::sole()->attachments()->count());
    }

    public function test_read_only_members_cannot_answer(): void
    {
        $this->box->members()->updateExistingPivot($this->member->id, ['can_reply' => false]);

        $this->page()->assertSee('not answer from it')->assertDontSee('Forward')
            ->call('compose', $this->email->id, 'reply')->assertForbidden();
    }

    public function test_losing_the_right_to_answer_stops_a_message_that_is_being_written(): void
    {
        $page = $this->page()->call('compose', $this->email->id, 'reply')->set('body', '<p>Halo</p>');
        $this->box->members()->updateExistingPivot($this->member->id, ['can_reply' => false]);

        $page->call('send')->assertForbidden();
        $this->assertSame(0, Email::count());
    }

    public function test_a_message_of_another_mailbox_cannot_be_answered_or_sorted(): void
    {
        $this->mailbox('rahasia@uns.test');
        Queue::swap(app('queue'));
        $other = $this->received($this->fixture('sederhana'), 'rahasia@uns.test');

        $this->page()->call('compose', $other->id, 'reply')->assertNotFound();
        $this->page()->call('toggleStar', $other->id)->assertNotFound();
        $this->assertFalse($other->fresh()->is_starred);
    }

    public function test_conversations_are_sorted(): void
    {
        $this->page()->call('toggleStar', $this->email->id);
        $this->assertTrue($this->email->fresh()->is_starred);

        $this->page()->call('markUnread')->assertDispatched('mini-leave', message: 'Marked as unread');
        $this->assertFalse($this->email->fresh()->is_read);

        $this->page()->call('archive')->assertDispatched('mini-leave', message: 'Conversation archived');
        $this->assertNotNull($this->email->fresh()->archived_at);

        $this->page()->assertSee('To inbox')->call('trash')->assertDispatched('mini-leave', message: 'Moved to trash');
        $this->page()->assertSee('This conversation is in the trash')->call('restore')->assertDontSee('To inbox');
        $this->assertNull($this->email->fresh()->trashed_at);
        $this->assertNull($this->email->fresh()->archived_at);
    }
}
