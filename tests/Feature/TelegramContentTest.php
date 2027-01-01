<?php

namespace Tests\Feature;

use App\Inbound\Telegram;
use App\Livewire\Mailboxes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class TelegramContentTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    /** @var list<string> methods Telegram refuses */
    private array $refused = [];

    private string $description = "Bad Request: can't parse entities";

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(fn (Request $r) => in_array(basename($r->url()), $this->refused, true)
            ? Http::response(['ok' => false, 'description' => $this->description], 400)
            : Http::response(['ok' => true, 'result' => ['message_id' => 1]]));
        Telegram::storeToken('123:abc');
    }

    /** @return list<array{0: string, 1: string}> method and HTML of every message */
    private function messages(): array
    {
        return Http::recorded()->map(fn ($pair) => [basename($pair[0]->url()), $pair[0]['rich_message']['html'] ?? $pair[0]['text']])->values()->all();
    }

    public function test_the_whole_email_is_in_the_message(): void
    {
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '-1001', 'telegram_topic_id' => 7]);
        $email = $this->received($this->fixture('lengkap'));

        $this->assertCount(1, $this->messages());
        [$method, $html] = $this->messages()[0];
        $this->assertSame('sendRichMessage', $method);
        $this->assertStringStartsWith('<h3>'.e($email->subject).'</h3><p><b>From:</b> ', $html);
        $this->assertStringContainsString('<b>To:</b> info@uns.test', $html);
        $this->assertStringContainsString('<b>Attachments:</b> '.e($email->attachments->first()->filename), $html);
        $this->assertStringContainsString("/dashboard/inbox/{$email->thread->uuid}", $html);
        $this->assertStringNotContainsString('<img', $html);

        $sent = Http::recorded()[0][0];
        $this->assertSame([7, true], [$sent['message_thread_id'], $sent['rich_message']['skip_entity_detection']]);
    }

    public function test_a_failed_sender_check_is_mentioned(): void
    {
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42']);
        $this->received("Authentication-Results: mx.test; dmarc=fail\r\n".$this->fixture('sederhana'));

        $this->assertStringContainsString('DMARC check failed', $this->messages()[0][1]);
    }

    public function test_a_refused_rich_message_is_sent_in_the_simple_form(): void
    {
        $this->refused = ['sendRichMessage'];
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42']);
        $this->received($this->fixture('sederhana'));

        $this->assertSame(['sendRichMessage', 'sendMessage'], array_column($this->messages(), 0));
        $this->assertStringContainsString('jadwal ujian', $this->messages()[1][1]);
        $this->assertStringContainsString('<b>From:</b>', $this->messages()[1][1]);
    }

    public function test_when_the_text_is_refused_twice_the_notice_still_goes_out(): void
    {
        $this->refused = ['sendRichMessage', 'sendMessage'];
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42']);
        $this->received($this->fixture('sederhana'));

        $this->assertCount(3, $this->messages());
        $this->assertStringNotContainsString('jadwal ujian', $this->messages()[2][1]);
    }

    public function test_an_unknown_chat_is_not_tried_in_other_forms(): void
    {
        $this->refused = ['sendRichMessage', 'sendMessage'];
        $this->description = 'Bad Request: chat not found';
        $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42']);
        $this->received($this->fixture('sederhana'));

        $this->assertCount(1, $this->messages());
    }

    public function test_the_form_turns_the_text_off_and_on(): void
    {
        $this->actingAs($this->owner());
        $box = $this->mailbox('info@uns.test', attrs: ['telegram_chat_id' => '42']);

        Livewire::test(Mailboxes::class)->call('edit', $box->id)->assertSet('telegram_content', true)
            ->set('telegram_content', false)->call('save')->assertHasNoErrors()
            ->call('create')->assertSet('telegram_content', true)
            ->call('edit', $box->id)->assertSet('telegram_content', false);
        $this->assertFalse($box->fresh()->telegram_content);
    }
}
