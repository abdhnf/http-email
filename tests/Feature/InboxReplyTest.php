<?php

namespace Tests\Feature;

use App\Inbound\ReplyComposer;
use App\Mail\Drivers\SmtpDriver;
use App\Models\InboundEmail;
use App\Models\User;
use App\Support\Address;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
