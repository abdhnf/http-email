<?php

namespace Tests\Feature;

use App\Inbound\ReplyComposer;
use App\Inbound\ReplyStats;
use App\Jobs\SendEmailJob;
use App\Livewire\Inbox\Compose;
use App\Livewire\Inbox\Index;
use App\Livewire\Inbox\Show;
use App\Livewire\Mini\Compose as MiniCompose;
use App\Livewire\Mini\Inbox as MiniInbox;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\MailThread;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Address;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\OpensMiniApp;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboxComposeTest extends TestCase
{
    use OpensMiniApp, RefreshDatabase, SendsInbound;

    private User $member;

    private Mailbox $box;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = $this->userWith(['view_inbox', 'send_emails']);
        $this->box = $this->mailbox('info@uns.test', $this->member, attrs: ['display_name' => 'Info UNS']);
    }

    private function userWith(array $permissions): User
    {
        return User::factory()->create(['role_id' => Role::create(['name' => 'R'.Role::count(), 'permissions' => $permissions])->id]);
    }

    private function write(array $input = []): Email
    {
        return app(ReplyComposer::class)->write($this->box, $this->member, $input + ['to' => ['"Budi, S.Kom" <budi@pengirim.test>'], 'cc' => [], 'subject' => 'Undangan rapat', 'body' => '<p>Rapat hari Kamis.</p>']);
    }

    /** What the recipient's mail program sends back: our Message-ID is gone, as with Resend or Amazon SES. */
    private function answerTo(Email $email, string $to = 'info@uns.test'): InboundEmail
    {
        $references = $email->headers['References'];

        return $this->received(str_replace(
            ['<satu@pengirim.test>', 'MIME-Version'],
            ['<jawaban@pengirim.test>', "In-Reply-To: <diganti@provider.test>\r\nReferences: {$references} <diganti@provider.test>\r\nMIME-Version"],
            $this->fixture('sederhana'),
        ), $to);
    }

    public function test_a_new_email_leaves_from_the_mailbox_and_starts_a_conversation(): void
    {
        Queue::fake();
        $this->actingAs($this->member)->get(route('inbox.compose'))->assertOk()->assertSee('Info UNS');

        $page = Livewire::test(Compose::class)
            ->set('to', '"Budi, S.Kom" <budi@pengirim.test>, dosen@uns.test')->set('subject', 'Undangan rapat')
            ->call('send')->assertHasErrors('body')
            ->set('body', '<p>Rapat <strong>Kamis</strong>.</p><script>x()</script>')
            ->set('files', [UploadedFile::fake()->createWithContent('agenda.txt', 'isi')])
            ->call('send')->assertHasNoErrors();

        $email = Email::sole();
        $page->assertRedirect(route('inbox.show', MailThread::sole()));
        $this->assertSame('info@uns.test', Address::emailOnly($email->from));
        $this->assertSame(['info@uns.test'], $email->reply_to);
        $this->assertCount(2, $email->to);
        $this->assertSame([$this->box->id, MailThread::sole()->id, $this->member->id, 'new'], [$email->mailbox_id, $email->thread_id, $email->sent_by_user_id, $email->inbox_mode]);
        $this->assertStringNotContainsString('script', $email->html);
        $this->assertSame('agenda.txt', $email->attachments()->sole()->filename);
        Queue::assertPushed(SendEmailJob::class, 1);

        // A second click while the page is being left sends nothing.
        $page->call('send');
        $this->assertSame(1, Email::count());
    }

    public function test_a_mistake_leaves_no_empty_conversation(): void
    {
        $this->actingAs($this->member);
        Livewire::test(Compose::class)->set('to', 'bukan-alamat')->set('body', '<p>Halo</p>')->call('send')->assertHasErrors('to');
        Livewire::test(Compose::class)->set('body', '<p>Halo</p>')->call('send')->assertHasErrors('to');

        $this->assertSame([0, 0], [Email::count(), MailThread::count()]);
    }

    public function test_the_mini_app_writes_new_emails_too(): void
    {
        Queue::fake();
        $this->connected($this->member);
        $second = $this->mailbox('akademik@uns.test', $this->member);
        $this->actingAs($this->member);

        Livewire::test(MiniInbox::class)->assertSee('New email');
        Livewire::withQueryParams(['mailbox' => (string) $second->id])->test(MiniCompose::class)->assertSet('mailbox', (string) $second->id)
            ->set('to', 'budi@pengirim.test')->set('body', '<p>Halo</p>')->call('send')
            ->assertHasNoErrors()->assertDispatched('mini-leave');

        $this->assertSame('(no subject)', Email::sole()->subject);
        $this->assertSame($second->id, Email::sole()->mailbox_id);
    }

    public function test_the_answer_joins_the_conversation_when_the_provider_replaced_our_message_id(): void
    {
        Queue::fake([SendEmailJob::class]);
        $email = $this->write();
        $answer = $this->answerTo($email);

        $this->assertSame($email->thread_id, $answer->thread_id);
        $this->assertFalse(MailThread::sole()->sent_only);
    }

    public function test_the_mark_of_a_conversation_does_not_open_it_to_another_mailbox(): void
    {
        Queue::fake([SendEmailJob::class]);
        $email = $this->write();
        $this->mailbox('lain@uns.test');

        $this->assertNotSame($email->thread_id, $this->answerTo($email, 'lain@uns.test')->thread_id);
    }

    public function test_who_may_write_new_emails(): void
    {
        $answersOnly = $this->userWith(['view_inbox']);
        $readOnly = $this->userWith(['view_inbox', 'send_emails']);
        $this->box->members()->attach($answersOnly, ['can_reply' => true]);
        $this->box->members()->attach($readOnly, ['can_reply' => false]);

        foreach ([$answersOnly, $readOnly, $this->userWith(['view_inbox', 'send_emails']), $this->owner()] as $user) {
            $this->actingAs($user);
            Livewire::test(Index::class)->assertDontSee('New email');
            Livewire::test(MiniInbox::class)->assertDontSee('New email');
            Livewire::test(Compose::class)->assertForbidden();
            Livewire::test(MiniCompose::class)->assertForbidden();
            try {
                app(ReplyComposer::class)->write($this->box, $user, ['to' => ['a@b.test'], 'cc' => [], 'subject' => 'x', 'body' => '<p>x</p>']);
                $this->fail('Not refused.');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(0, Email::count());
    }

    public function test_another_mailbox_or_a_lost_right_is_refused_while_sending(): void
    {
        $this->actingAs($this->member);
        $foreign = $this->mailbox('rahasia@uns.test');
        $ready = fn () => Livewire::test(Compose::class)->set('to', 'budi@pengirim.test')->set('body', '<p>Halo</p>');

        $ready()->set('mailbox', (string) $foreign->id)->call('send')->assertForbidden();
        $open = $ready();
        $this->box->update(['is_active' => false]);
        $open->call('send')->assertForbidden();
        $this->assertSame(0, Email::count());
    }

    public function test_the_sent_folder(): void
    {
        Queue::fake([SendEmailJob::class]);
        $this->actingAs($this->member);
        $email = $this->write();
        $received = $this->received($this->fixture('lengkap'));
        $list = fn (string $folder, string $search = '') => Livewire::withQueryParams(['folder' => $folder, 'search' => $search])->test(Index::class);

        $list('sent')->assertSee('Undangan rapat')->assertSee('To Budi, S.Kom')->assertDontSee('Résumé dan foto');
        foreach (['inbox', 'starred', 'archive', 'trash'] as $folder) {
            $list($folder)->assertDontSee('Undangan rapat');
        }
        $list('sent', 'budi@pengirim')->assertSee('Undangan rapat');
        $list('sent', 'tidak ada')->assertSee('No mail matches');
        Livewire::withQueryParams(['folder' => 'sent'])->test(MiniInbox::class)->assertSee('To Budi, S.Kom');
        Livewire::test(Show::class, ['thread' => $email->thread->uuid ?? MailThread::find($email->thread_id)->uuid])
            ->assertSee('Nobody has answered yet')->assertDontSee('Archive')->assertDontSee('in the trash');

        // A conversation we answered is in both, until it is trashed.
        app(ReplyComposer::class)->send($received, $this->member, 'reply', ['to' => ['x@pengirim.test'], 'cc' => [], 'subject' => 'Re: Résumé dan foto', 'body' => '<p>Ya</p>']);
        $list('inbox')->assertSee('Résumé dan foto');
        $list('sent')->assertSee('Résumé dan foto');
        $received->update(['trashed_at' => now()]);
        $list('sent')->assertDontSee('Résumé dan foto');

        $this->actingAs($this->userWith(['view_inbox']));
        $list('sent')->assertDontSee('Undangan rapat');
    }

    public function test_unanswered_mail_is_kept_as_long_as_received_mail(): void
    {
        Queue::fake([SendEmailJob::class]);
        $email = $this->write();
        $answered = $this->write(['subject' => 'Dijawab']);
        $email->update(['status' => 'sent']);
        $answered->update(['status' => 'sent']);
        $this->answerTo($answered)->update(['trashed_at' => now()]);
        $this->travel(400)->days();
        $clean = function () {
            $this->artisan('inbound:prune')->assertSuccessful();
            $this->artisan('emails:prune')->assertSuccessful();
        };

        // The trashed conversation goes, and does not come back in Sent without the answer.
        $clean();
        $this->assertSame([$email->thread_id], MailThread::pluck('id')->all());
        $this->assertSame([$email->id], Email::pluck('id')->all());

        Setting::put('inbound_retention_days', 365);
        $clean();
        $this->assertSame([0, 0], [MailThread::count(), Email::count()]);
    }

    public function test_conversations_we_started_have_no_first_reply_time(): void
    {
        Queue::fake([SendEmailJob::class]);
        $this->answerTo($this->write());
        $this->travel(25)->hours();
        $stats = new ReplyStats(now()->toImmutable()->subDays(7));

        $this->assertSame(0, $stats->firstReply()[0]['unanswered'] ?? 0);
        $this->assertSame(1, $stats->waiting()[0]['overdue']);
    }
}
