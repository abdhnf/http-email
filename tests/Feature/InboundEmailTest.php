<?php

namespace Tests\Feature;

use App\Inbound\Telegram;
use App\Jobs\ParseInboundEmailJob;
use App\Models\InboundEmail;
use App\Models\MailThread;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboundEmailTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    public function test_the_original_is_stored_byte_for_byte_and_parsed(): void
    {
        $this->mailbox('info@uns.test');
        $raw = $this->fixture('sederhana').random_bytes(300_000);

        $email = $this->received($raw, envelope: ['received_at' => '2026-12-26T08:00:00Z']);

        $this->assertSame("inbound/2026/12/{$email->id}.eml", $email->raw_path);
        $this->assertSame($raw, Storage::disk('local')->get($email->raw_path));
        $this->assertSame(['parsed', 'Pertanyaan jadwal', 'satu@pengirim.test', 'budi@pengirim.test'],
            [$email->status, $email->subject, $email->message_id, $email->from_email]);
        $this->assertSame([], Storage::disk('local')->files('inbound/tmp'));
    }

    public function test_the_same_delivery_twice_is_stored_once(): void
    {
        $this->mailbox('info@uns.test');
        $id = (string) Str::uuid();

        $this->deliver($this->fixture('sederhana'), envelope: ['delivery_id' => $id])->assertStatus(202);
        $this->deliver($this->fixture('sederhana'), envelope: ['delivery_id' => $id])->assertStatus(200);

        $this->assertSame(1, InboundEmail::count());
    }

    public function test_unknown_and_inactive_mailboxes_answer_404(): void
    {
        $this->mailbox('lama@uns.test', attrs: ['is_active' => false]);

        $this->deliver('x', 'tidakada@uns.test')->assertStatus(404)->assertJson(['name' => 'mailbox_not_found']);
        $this->deliver('x', 'lama@uns.test')->assertStatus(404);
    }

    public function test_damaged_bodies_are_not_accepted(): void
    {
        $this->mailbox('info@uns.test');

        $this->deliver('halo', envelope: ['md5' => md5('lain')])->assertStatus(500);
        $this->deliver('halo', envelope: ['size' => 99])->assertStatus(500);
        $this->assertSame(0, InboundEmail::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_oversized_mail_and_malformed_envelopes_are_set_aside(): void
    {
        $this->mailbox('info@uns.test');
        config(['mailroute.inbound_max_bytes' => 1024]);

        $this->deliver(str_repeat('a', 1025))->assertStatus(413);
        $this->deliver(str_repeat('a', 5000), envelope: ['size' => 10])->assertStatus(413);
        $this->deliver('x', envelope: ['delivery_id' => '../../../etc/passwd'])->assertStatus(422);
        $this->signed('POST', '/inbound/email', 'bukan-json', 'x')->assertStatus(422);
    }

    public function test_bounces_without_an_envelope_sender_are_accepted(): void
    {
        $this->mailbox('info@uns.test');

        $this->assertSame('', $this->received($this->fixture('sederhana'), envelope: ['from' => ''])->envelope_from);
    }

    public function test_mail_that_cannot_be_parsed_still_reaches_the_inbox(): void
    {
        $this->mailbox('info@uns.test');
        Queue::fake();
        $email = $this->received($this->fixture('sederhana'));

        (new ParseInboundEmailJob($email->id))->failed(new \RuntimeException("rusak\0"));

        $email->refresh();
        $this->assertSame(['failed', 'rusak'], [$email->status, $email->parse_error]);
        $this->assertNotNull($email->thread_id);
    }

    public function test_parsing_again_replaces_attachments_and_keeps_the_conversation(): void
    {
        $this->mailbox('info@uns.test');
        $email = $this->received($this->fixture('lengkap'));
        $thread = $email->thread_id;
        $email->update(['status' => 'received']);

        dispatch_sync(new ParseInboundEmailJob($email->id));

        $this->assertSame(2, $email->attachments()->count());
        $this->assertCount(2, Storage::disk('local')->allFiles($email->attachmentDirectory()));
        $this->assertSame($thread, $email->fresh()->thread_id);
    }

    public function test_replies_join_their_conversation_but_equal_subjects_do_not(): void
    {
        $this->mailbox('info@uns.test');
        $this->mailbox('lain@uns.test');
        $first = $this->received($this->fixture('sederhana'));
        $reply = $this->received($this->fixture('lengkap'));
        $sameSubject = $this->received(str_replace('<satu@', '<tiga@', $this->fixture('sederhana')));
        $otherMailbox = $this->received($this->fixture('lengkap'), 'lain@uns.test');

        $this->assertSame($first->thread_id, $reply->thread_id);
        $this->assertNotSame($first->thread_id, $sameSubject->thread_id);
        $this->assertNotSame($first->thread_id, $otherMailbox->thread_id);
    }

    public function test_retention_removes_files_and_empty_conversations(): void
    {
        $this->mailbox('info@uns.test');
        $trashed = $this->received($this->fixture('lengkap'));
        $trashed->update(['trashed_at' => now()->subDays(31)]);
        $recent = $this->received($this->fixture('sederhana'));
        $recent->update(['trashed_at' => now()->subDays(29)]);
        $old = $this->received(str_replace('<satu@', '<tua@', $this->fixture('sederhana')), envelope: ['received_at' => now()->subYear()->toIso8601String()]);

        $this->artisan('inbound:prune')->assertSuccessful();

        $this->assertNull($trashed->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($old->fresh(), 'kept forever by default');
        $this->assertFalse(Storage::disk('local')->exists($trashed->raw_path));
        $this->assertSame([], Storage::disk('local')->allFiles($trashed->attachmentDirectory()));

        Setting::put('inbound_retention_days', 90);
        $this->artisan('inbound:prune')->assertSuccessful();
        $this->assertNull($old->fresh());
        $this->assertSame(1, MailThread::count());
    }

    public function test_stuck_mail_is_parsed_later(): void
    {
        $this->mailbox('info@uns.test');
        Queue::fake();
        $email = $this->received($this->fixture('sederhana'));
        $this->travel(31)->minutes();

        $this->artisan('inbound:recover')->assertSuccessful();

        Queue::assertPushed(ParseInboundEmailJob::class, 2);
    }

    public function test_telegram_gets_no_content_when_the_mailbox_keeps_it_out(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        Telegram::storeToken('123:abc');
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42', 'telegram_content' => false]);

        $email = $this->received(str_replace('Pertanyaan jadwal', 'A <b>& B', $this->fixture('sederhana')));

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['chat_id'] === '42'
            && str_contains($r['text'], 'A &lt;b&gt;&amp; B')
            && str_contains($r['text'], "/dashboard/inbox/{$email->thread->uuid}")
            && ! str_contains($r['text'], 'jadwal ujian'));
        $this->assertStringNotContainsString('123:abc', json_encode(Setting::find('telegram_bot_token')->value));
    }

    public function test_a_telegram_outage_does_not_affect_the_email(): void
    {
        Http::fake(['api.telegram.org/*' => Http::failedConnection()]);
        Telegram::storeToken('123:abc');
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42']);

        $this->assertSame('parsed', $this->received($this->fixture('sederhana'))->status);
    }
}
