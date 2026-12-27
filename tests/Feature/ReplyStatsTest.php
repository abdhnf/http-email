<?php

namespace Tests\Feature;

use App\Inbound\MimeParser;
use App\Inbound\ReplyComposer;
use App\Inbound\ReplyStats;
use App\Livewire\InboxHealth;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class ReplyStatsTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private User $user;

    private Mailbox $box;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->provider('A');
        $this->user = $this->owner();
        $this->box = $this->mailbox('info@uns.test', $this->user);
    }

    /** Mail as the Worker delivers it; $to is the earlier message it answers. */
    private function mail(?InboundEmail $to = null, string $headers = '', array $envelope = [], string $address = 'info@uns.test'): InboundEmail
    {
        $id = 'm'.++$this->n.'@pengirim.test';
        $reply = $to ? "In-Reply-To: <{$to->message_id}>\r\n" : '';

        return $this->received("From: Budi <budi@pengirim.test>\r\nTo: {$address}\r\nSubject: Halo\r\nMessage-ID: <{$id}>\r\n{$reply}{$headers}\r\nIsi pesan.\r\n", $address, $envelope);
    }

    private function answer(InboundEmail $email, string $mode = 'reply'): Email
    {
        $composer = app(ReplyComposer::class);

        return $composer->send($email, $this->user, $mode, ['body' => '<p>Baik.</p>'] + ($mode === 'forward' ? ['to' => ['lain@uns.test']] : []) + $composer->draft($email, $mode));
    }

    /** @return array{median: ?float, answered: int, unanswered: int} */
    private function firstReply(int $days = 7, int $mailbox = 0): array
    {
        return $this->stats($days)->firstReply()[$mailbox];
    }

    private function overdue(int $days = 7): int
    {
        return $this->stats($days)->waiting()[0]['overdue'];
    }

    private function stats(int $days): ReplyStats
    {
        return new ReplyStats(CarbonImmutable::today()->subDays($days - 1));
    }

    public function test_without_mail_there_is_nothing_to_report(): void
    {
        $this->assertSame(['median' => null, 'answered' => 0, 'unanswered' => 0], $this->firstReply());
        $this->assertSame([0 => ['overdue' => 0, 'earlier' => 0]], $this->stats(7)->waiting());
    }

    public function test_a_conversation_counts_once_with_its_first_reply(): void
    {
        $first = $this->mail();
        $this->travel(10)->minutes();
        $second = $this->mail($first);
        $this->travel(10)->minutes();
        $this->answer($second);
        $this->travel(5)->hours();
        $this->answer($second, 'reply_all');

        // From the first message, not from the one that was answered.
        $this->assertSame($first->thread_id, $second->thread_id);
        $this->assertSame(['median' => 1200.0, 'answered' => 1, 'unanswered' => 0], $this->firstReply());
    }

    public function test_the_median_leaves_out_conversations_without_a_reply(): void
    {
        foreach ([60, 120, 600] as $seconds) {
            $email = $this->mail();
            $this->travel($seconds)->seconds();
            $this->answer($email);
        }
        $this->mail();

        $this->assertSame(['median' => 120.0, 'answered' => 3, 'unanswered' => 1], $this->firstReply());
    }

    public function test_forwards_and_replies_that_did_not_go_out_are_not_answers(): void
    {
        $forwarded = $this->mail();
        $failed = $this->mail();
        $canceled = $this->mail();
        $this->travel(1)->hours();
        $this->assertSame('forward', $this->answer($forwarded, 'forward')->inbox_mode);
        $this->answer($failed)->update(['status' => 'failed']);
        $this->answer($canceled)->update(['status' => 'canceled']);
        $this->travel(24)->hours();

        $this->assertSame(['median' => null, 'answered' => 0, 'unanswered' => 3], $this->firstReply());
        $this->assertSame(3, $this->overdue());

        // A second try that works does count, from the first message on.
        $this->answer($failed);
        $this->assertSame(['median' => 90000.0, 'answered' => 1, 'unanswered' => 2], $this->firstReply());
        $this->assertSame(2, $this->overdue());
    }

    public function test_a_queued_reply_is_an_answer(): void
    {
        $email = $this->mail();
        Queue::fake();
        $this->travel(25)->hours();
        $this->assertSame('queued', $this->answer($email)->status);
        $this->assertSame(0, $this->overdue());
    }

    public function test_waiting_starts_after_24_hours_and_a_reminder_does_not_restart_it(): void
    {
        $email = $this->mail();
        $this->travel(23)->hours();
        $this->mail($email);
        $this->travel(1)->hours();
        $this->assertSame(0, $this->overdue());
        $this->travel(1)->seconds();
        $this->assertSame(1, $this->overdue());
    }

    public function test_new_mail_after_a_reply_waits_again(): void
    {
        $email = $this->mail();
        $this->travel(1)->minutes();
        $this->answer($email);
        $this->travel(3)->days();
        $this->assertSame(0, $this->overdue());

        $this->mail($email);
        $this->travel(24)->hours();
        $this->assertSame(0, $this->overdue());
        $this->travel(1)->seconds();
        $this->assertSame(1, $this->overdue());
    }

    public function test_archived_and_trashed_conversations_do_not_wait(): void
    {
        $this->mail()->update(['archived_at' => now()]);
        $this->mail()->update(['trashed_at' => now()]);
        $this->travel(2)->days();
        $this->assertSame(0, $this->overdue());
    }

    public function test_a_bounce_does_not_wait(): void
    {
        $this->mail(envelope: ['from' => '']);
        $answered = $this->mail();
        $this->travel(1)->minutes();
        $this->answer($answered);
        $this->travel(1)->minutes();
        $this->mail($answered, envelope: ['from' => '']);
        $this->travel(2)->days();

        $this->assertSame(['median' => 60.0, 'answered' => 1, 'unanswered' => 0], $this->firstReply());
        $this->assertSame(0, $this->overdue());
    }

    public function test_automatic_mail_is_recognised_by_its_headers(): void
    {
        foreach ([
            "List-Id: <berita.uns.test>\r\n" => true,
            "List-Unsubscribe: <mailto:stop@x.test>\r\n" => true,
            "Precedence: bulk\r\n" => true,
            "Precedence: LIST\r\n" => true,
            "Precedence: junk\r\n" => true,
            "Precedence: first-class\r\n" => false,
            "Auto-Submitted: auto-generated\r\n" => true,
            "Auto-Submitted: auto-replied; owner-email=\"a@x.test\"\r\n" => true,
            "Auto-Submitted: No\r\n" => false,
            "Auto-Submitted: no (comment)\r\n" => false,
            '' => false,
        ] as $headers => $automated) {
            $email = $this->mail(headers: $headers);
            $this->assertSame($automated, $email->is_automated, $headers);
            $this->assertSame($automated, app(MimeParser::class)->isAutomated($email->raw_path), "headers only: {$headers}");
        }
    }

    public function test_newsletters_are_left_out_also_when_somebody_answered(): void
    {
        $this->mail(headers: "Auto-Submitted: auto-generated\r\n");
        $newsletter = $this->mail(headers: "List-Id: <berita.uns.test>\r\n");
        $this->travel(1)->minutes();
        $this->answer($newsletter);
        $this->travel(1)->minutes();
        $this->mail($newsletter);
        $normal = $this->mail(headers: "Auto-Submitted: no\r\n");
        $this->travel(2)->days();

        $this->assertSame(['median' => null, 'answered' => 0, 'unanswered' => 1], $this->firstReply());
        $this->assertSame(1, $this->overdue());

        // An out-of-office message in an answered conversation does not make it wait again.
        $this->answer($normal);
        $this->travel(1)->minutes();
        $this->mail($normal, "Auto-Submitted: auto-replied\r\n");
        $this->travel(2)->days();
        $this->assertSame(0, $this->overdue());
    }

    public function test_numbers_follow_the_period_and_the_mailbox(): void
    {
        $other = $this->mailbox('lain@uns.test', $this->user);
        $old = $this->mail();
        $this->travel(10)->days();
        $new = $this->mail(address: 'lain@uns.test');
        $this->travel(30)->hours();
        $this->answer($new);
        $this->mail(address: 'lain@uns.test');
        $this->travel(25)->hours();

        $this->assertSame(['median' => 108000.0, 'answered' => 1, 'unanswered' => 1], $this->firstReply(7));
        $this->assertSame(['median' => 108000.0, 'answered' => 1, 'unanswered' => 1], $this->firstReply(7, $other->id));
        $this->assertArrayNotHasKey($old->mailbox_id, $this->stats(7)->firstReply());
        $this->assertSame(['overdue' => 1, 'earlier' => 1], $this->stats(7)->waiting()[0]);
        $this->assertSame(['overdue' => 0, 'earlier' => 1], $this->stats(7)->waiting()[$this->box->id]);
        $this->assertSame(['overdue' => 1, 'earlier' => 0], $this->stats(30)->waiting()[$this->box->id]);

        $this->actingAs($this->user);
        Livewire::test(InboxHealth::class)->assertSee('1 d 6 h')->assertSee('plus 1 from before')->assertDontSee('Budi')->assertDontSee('Halo');
    }

    public function test_mail_from_before_the_mark_is_looked_at_again(): void
    {
        $newsletter = $this->mail(headers: "List-Id: <berita.uns.test>\r\n");
        $normal = $this->mail();
        $gone = $this->mail();
        InboundEmail::query()->update(['is_automated' => null]);
        Storage::disk('local')->delete($gone->raw_path);

        $this->artisan('inbound:classify')->expectsOutput('Looked at 3 received email(s).');
        $this->assertSame([true, false, false], [$newsletter->fresh()->is_automated, $normal->fresh()->is_automated, $gone->fresh()->is_automated]);
        $this->artisan('inbound:classify')->expectsOutput('Looked at 0 received email(s).');
    }

    public function test_the_migration_tells_old_forwards_from_replies(): void
    {
        $email = $this->mail();
        $withoutId = $this->mail();
        $withoutId->update(['message_id' => null]);
        $sent = [
            $this->answer($email)->id => 'reply',
            $this->answer($withoutId)->id => 'reply',
            $this->answer($email, 'forward')->id => 'forward',
        ];
        // Somebody answers a mail that holds a forward: the line is there, but quoted.
        $withoutId->update(['text' => "---------- Forwarded message ----------\nFrom: a@x.test"]);
        $sent[$this->answer($withoutId)->id] = 'reply';

        $migration = require database_path('migrations/2026_12_27_000005_add_reply_tracking.php');
        $migration->down();
        $migration->up();

        $this->assertEquals($sent, DB::table('emails')->pluck('inbox_mode', 'id')->all());
    }
}
