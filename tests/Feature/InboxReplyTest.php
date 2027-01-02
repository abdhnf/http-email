<?php

namespace Tests\Feature;

use App\Inbound\ReplyComposer;
use App\Jobs\SendEmailJob;
use App\Livewire\Inbox\Show;
use App\Mail\Drivers\SmtpDriver;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use App\Support\Address;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboxReplyTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private User $user;

    private ReplyComposer $composer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider('A');
        $this->user = $this->owner();
        $this->composer = app(ReplyComposer::class);
        $this->mailbox('info@uns.test', $this->user, attrs: ['display_name' => 'Info UNS']);
    }

    private function send(InboundEmail $email, string $mode = 'reply', array $input = [])
    {
        return $this->composer->send($email, $this->user, $mode, $input + $this->composer->draft($email, $mode) + ['body' => 'Baik, terima kasih.']);
    }

    public function test_reply_has_mailbox_sender_and_thread_headers(): void
    {
        $email = $this->received($this->fixture('lengkap'));

        // A "from" in the input is ignored.
        $sent = $this->send($email, input: ['from' => 'rektor@uns.test']);

        $this->assertSame('info@uns.test', Address::emailOnly($sent->from));
        $this->assertSame('Info UNS', Address::displayName($sent->from));
        $this->assertSame(['info@uns.test'], $sent->reply_to);
        $this->assertSame('balas@pengirim.test', Address::emailOnly($sent->to[0]));
        $this->assertSame('Re: Résumé dan foto', $sent->subject);
        $this->assertSame('<dua@pengirim.test>', $sent->headers['In-Reply-To']);
        $this->assertSame('<nol@pengirim.test> <satu@pengirim.test> <dua@pengirim.test>', $sent->headers['References']);
        $this->assertSame([$email->mailbox_id, $email->thread_id, $this->user->id], [$sent->mailbox_id, $sent->thread_id, $sent->sent_by_user_id]);
        $this->assertStringContainsString('> Café terlampir.', $sent->text);
        $this->assertSame('sent', $sent->fresh()->status);
        $this->assertSame([['name' => 'source', 'value' => 'inbox']], $sent->tags);
    }

    public function test_a_reply_is_sent_as_html_and_as_text(): void
    {
        $email = $this->received($this->fixture('lengkap'));
        $email->update(['text' => "Baris <b>satu</b>\nBaris dua"]);

        $sent = $this->send($email, input: ['body' => '<p>Halo <strong>Siti</strong>,</p><ul><li>Satu</li><li><a href="https://uns.test/a">Jadwal</a></li></ul>']);

        $this->assertStringStartsWith('<p>Halo <strong>Siti</strong>,</p><ul><li>Satu</li><li><a href="https://uns.test/a">Jadwal</a></li></ul>', $sent->html);
        // The original is quoted as text, so its markup cannot reach the reply.
        $this->assertStringContainsString('Baris &lt;b&gt;satu&lt;/b&gt;<br />', $sent->html);
        $this->assertStringContainsString("Halo Siti,\n\n- Satu\n- Jadwal (https://uns.test/a)", $sent->text);
        $this->assertStringContainsString("\n> Baris <b>satu</b>\n> Baris dua", $sent->text);

        $sent = $this->send($email, input: ['body' => '<p>Singkat</p>', 'quote' => false]);
        $this->assertSame(['<p>Singkat</p>', 'Singkat'], [$sent->html, $sent->text]);
    }

    public function test_only_editor_formatting_survives_in_a_reply(): void
    {
        $sent = $this->send($this->received($this->fixture('sederhana')), input: ['quote' => false, 'body' => '<p style="text-align: center; background: url(https://x.test/a)" onclick="x()">Halo</p>'
            .'<script>alert(1)</script><style>p{color:red}</style><iframe src="https://x.test"></iframe><form action="https://x.test"><input name="a"></form>'
            .'<a href="javascript:alert(1)">klik</a><img src="data:image/png;base64,AAAA" onerror="x()"><img src="https://uns.test/logo.png" alt="Logo">']);

        $this->assertStringContainsString('<p style="text-align: center">Halo</p>', $sent->html);
        $this->assertStringContainsString('<img src="https://uns.test/logo.png" alt="Logo"', $sent->html);
        $this->assertDoesNotMatchRegularExpression('/script|alert|onclick|onerror|iframe|<form|<input|<style|x\.test|data:/i', $sent->html);
    }

    public function test_a_forward_without_a_note_starts_with_the_original_header(): void
    {
        $sent = $this->send($this->received($this->fixture('sederhana')), 'forward', ['to' => ['rekan@uns.test'], 'body' => '']);

        $this->assertStringStartsWith('<div>---------- Forwarded message', $sent->html);
        $this->assertStringStartsWith('---------- Forwarded message', $sent->text);
    }

    public function test_the_built_message_keeps_the_thread_headers(): void
    {
        $sent = $this->send($this->received($this->fixture('lengkap')));
        $mime = (new SmtpDriver([]))->buildMime($this->drivers->messages[0])->toString();

        $this->assertStringContainsString('In-Reply-To: <dua@pengirim.test>', $mime);
        $this->assertStringContainsString('<nol@pengirim.test>', $mime);
    }

    public function test_line_breaks_in_received_ids_cannot_add_headers(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $email->update(['message_id' => "x@y>\r\nBcc: korban@z.test", 'references' => ["a@b\r\nX-Evil: 1"]]);

        foreach ($this->send($email)->headers as $value) {
            $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $value);
        }
    }

    public function test_reply_all_leaves_out_the_mailbox_itself(): void
    {
        $sent = $this->send($this->received($this->fixture('lengkap')), 'reply_all');

        $this->assertSame(['dosen@uns.test', 'arsip@pengirim.test'], array_map(Address::emailOnly(...), $sent->cc));
    }

    public function test_an_answer_to_our_reply_joins_the_conversation(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $sent = $this->send($email);
        $sent->update(['provider_message_id' => '<kita@uns.test>']);

        $answer = $this->received(str_replace(
            ['<satu@pengirim.test>', 'MIME-Version'],
            ['<baru@pengirim.test>', "In-Reply-To: <kita@uns.test>\r\nMIME-Version"],
            $this->fixture('sederhana'),
        ));

        $this->assertSame($email->thread_id, $answer->thread_id);
    }

    public function test_can_reply_and_membership_are_enforced(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $email->mailbox->members()->updateExistingPivot($this->user->id, ['can_reply' => false]);

        $this->expectException(AuthorizationException::class);
        $this->send($email);
    }

    public function test_an_owner_who_is_not_a_member_cannot_reply(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $this->user = $this->owner();

        $this->expectException(AuthorizationException::class);
        $this->send($email);
    }

    public function test_forward_carries_attachments_and_inline_images(): void
    {
        $sent = $this->send($this->received($this->fixture('lengkap')), 'forward', ['to' => ['rekan@uns.test']]);

        $this->assertSame('Fwd: Résumé dan foto', $sent->subject);
        $this->assertCount(2, $sent->attachments);
        $this->assertStringContainsString('cid:inline-0@mailroute', $sent->html);
        $this->assertNull($sent->headers);
        // The inline id must be one the SMTP driver accepts.
        $mime = (new SmtpDriver([]))->buildMime($this->drivers->messages[0])->toString();
        $this->assertStringContainsString('inline-0@mailroute', $mime);
    }

    /** Replaces the provider of setUp() with these: name => default sender. */
    private function providers(array $senders): void
    {
        Provider::query()->delete();
        $priority = 0;
        foreach ($senders as $name => $from) {
            $this->provider($name, ['from_address' => $from, 'priority' => $priority += 10]);
        }
    }

    public function test_the_default_sender_of_a_provider_on_the_same_domain_does_not_replace_the_mailbox(): void
    {
        $this->providers(['Same' => 'UNS <noreply@UNS.test>']);

        $sent = $this->send($this->received($this->fixture('sederhana')));

        $this->assertSame('sent', $sent->fresh()->status);
        $this->assertSame('info@uns.test', Address::emailOnly($this->drivers->messages[0]->from));
        $this->assertSame('Info UNS', Address::displayName($this->drivers->messages[0]->from));
        $this->assertSame(['info@uns.test'], $this->drivers->messages[0]->replyTo);
    }

    public function test_providers_of_another_domain_are_skipped_by_the_route_and_as_a_fallback(): void
    {
        // A subdomain is another domain too.
        $this->providers(['Other' => 'noreply@other.test', 'Sub' => 'noreply@mail.uns.test', 'Same' => 'noreply@uns.test', 'Open' => null]);
        $this->rule('Default', ['Other' => [1, 1000], 'Same' => [2, 1]], ['is_default' => true, 'strategy' => 'weighted']);
        $this->drivers->behave('Same', 'transient');

        $sent = $this->send($this->received($this->fixture('sederhana')));

        // "Same" comes from the route, "Open" is the fallback; the other two are never asked.
        $this->assertSame(['Same', 'Open'], array_column($this->drivers->sent, 0));
        $this->assertSame('sent', $sent->fresh()->status);
        $this->assertSame('info@uns.test', Address::emailOnly($this->drivers->messages[1]->from));
    }

    public function test_a_reply_fails_with_an_explanation_when_no_provider_may_send_it(): void
    {
        $this->providers(['Other' => 'noreply@other.test']);

        $sent = $this->send($this->received($this->fixture('sederhana')))->fresh();

        $this->assertSame('failed', $sent->status);
        $this->assertStringContainsString('No active provider can send from @uns.test', $sent->failed_reason);
        $this->assertSame([], $this->drivers->sent);
    }

    public function test_a_reply_waits_only_for_a_resting_provider_that_may_send_it(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        Queue::fake();
        $this->providers(['Other' => 'noreply@other.test', 'Same' => 'noreply@uns.test']);
        Provider::where('name', 'Other')->update(['cooldown_until' => now()->addMinutes(5)]);
        Provider::where('name', 'Same')->update(['cooldown_until' => now()->addHour()]);
        $sent = $this->send($email);

        $job = (new SendEmailJob($sent->id))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        $this->assertSame('queued', $sent->fresh()->status);
        $this->assertStringContainsString('Waiting for sending capacity until '.now()->addHour()->utc()->format('H:i'), $sent->fresh()->failed_reason);
    }

    public function test_other_mail_still_uses_every_provider_with_its_default_sender(): void
    {
        $this->providers(['Other' => 'noreply@other.test']);

        $email = Email::create(['from' => 'Info <info@uns.test>', 'to' => ['user@example.com'], 'subject' => 'Hi', 'text' => 'Hi', 'status' => 'queued']);
        dispatch_sync(new SendEmailJob($email->id));

        $this->assertSame('sent', $email->fresh()->status);
        $this->assertSame('noreply@other.test', Address::emailOnly($this->drivers->messages[0]->from));
    }

    public function test_a_provider_of_another_domain_sends_a_reply_only_when_somebody_chose_it(): void
    {
        $this->providers(['Other' => 'Other <noreply@other.test>']);
        $email = $this->received($this->fixture('sederhana'));
        $failed = $this->send($email)->fresh();
        $this->assertSame('failed', $failed->status);

        $sender = User::factory()->create(['role_id' => Role::create(['name' => 'Sender', 'permissions' => ['view_inbox', 'send_emails']])->id]);
        $failed->mailbox->members()->attach($sender, ['can_reply' => true]);
        $choice = 'provider:'.Provider::value('id');
        $page = Livewire::actingAs($sender)->test(Show::class, ['thread' => $email->thread->uuid]);
        in_array($failed->id, $page->get('open'), true) || $page->call('toggle', $failed->id);

        $page->assertSee('No active provider can send from @uns.test')->assertSee('Provider: Other (sends as noreply@other.test)')->assertSee('Send again')
            ->set("again.{$failed->id}", 'provider:999999')->call('sendAgain', $failed->id)->assertDispatched('toast', type: 'error');
        $this->assertSame('failed', $failed->fresh()->status);

        $page->set("again.{$failed->id}", $choice)->call('sendAgain', $failed->id)->assertDispatched('toast', message: 'Queued for delivery');
        $this->assertSame('sent', $failed->fresh()->status);
        // The provider may not know the mailbox domain, so its default sender is used and answers go to the mailbox.
        $this->assertSame('"Other" <noreply@other.test>', $this->drivers->messages[0]->from);
        $this->assertSame(['info@uns.test'], $this->drivers->messages[0]->replyTo);
        $this->assertSame('info@uns.test', Address::emailOnly($failed->fresh()->from));

        // A message that left cannot be sent twice.
        $page->call('sendAgain', $failed->id)->assertDispatched('toast', message: 'This message is already on its way');
        $this->assertCount(1, $this->drivers->sent);
    }

    public function test_a_chosen_provider_keeps_the_mailbox_address_unless_its_default_sender_is_on_another_domain(): void
    {
        $this->providers(['Same' => 'noreply@uns.test', 'Open' => null, 'Other' => 'noreply@other.test']);
        $sent = $this->send($this->received($this->fixture('sederhana')));

        foreach (['Same' => 'info@uns.test', 'Open' => 'info@uns.test', 'Other' => 'noreply@other.test'] as $name => $from) {
            Email::query()->update(['status' => 'queued', 'forced_provider_id' => Provider::where('name', $name)->value('id')]);
            dispatch_sync(new SendEmailJob($sent->id));
            $message = collect($this->drivers->messages)->last();
            $this->assertSame([$from, 'Info UNS'], [Address::emailOnly($message->from), Address::displayName($message->from)], $name);
            $this->assertSame(['info@uns.test'], $message->replyTo);
        }
    }

    public function test_choosing_a_provider_needs_the_right_to_send(): void
    {
        $email = $this->received($this->fixture('sederhana'));
        $member = User::factory()->create(['role_id' => Role::create(['name' => 'Answers', 'permissions' => ['view_inbox']])->id]);
        $email->thread->mailbox->members()->attach($member, ['can_reply' => true]);
        $choice = 'provider:'.Provider::value('id');

        $page = Livewire::actingAs($member)->test(Show::class, ['thread' => $email->thread->uuid])
            ->call('compose', $email->id, 'reply')->assertDontSee('Send via');
        $page->set('body', '<p>x</p>')->set('via', $choice)->call('send')->assertForbidden();
        $this->assertSame(0, Email::count());

        // Another try follows what the message was sent with.
        $page = Livewire::actingAs($member)->test(Show::class, ['thread' => $email->thread->uuid])->call('compose', $email->id, 'reply');
        $page->set('body', '<p>x</p>')->call('send')->assertHasNoErrors();
        $sent = Email::sole();
        $sent->update(['status' => 'failed', 'failed_reason' => 'x']);
        $page->set("again.{$sent->id}", $choice)->call('sendAgain', $sent->id);
        $this->assertSame(['sent', null], [$sent->fresh()->status, $sent->fresh()->forced_provider_id]);

        // Read only: no second try either.
        Email::query()->update(['status' => 'failed']);
        $email->thread->mailbox->members()->updateExistingPivot($member->id, ['can_reply' => false]);
        Livewire::actingAs($member)->test(Show::class, ['thread' => $email->thread->uuid])->assertDontSee('Send again')->call('sendAgain', $sent->id)->assertForbidden();
        $this->assertSame('failed', $sent->fresh()->status);
    }
}
