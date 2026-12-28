<?php

namespace Tests\Feature;

use App\Inbound\Telegram;
use App\Inbound\WorkerStatus;
use App\Livewire\InboxHealth;
use App\Livewire\Settings;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboundAlertsTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private bool $telegramUp = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        Http::fake(fn () => Http::response(['ok' => $this->telegramUp], $this->telegramUp ? 200 : 502));
        Telegram::storeToken('123:abc');
        Setting::put('alert_telegram_chat_id', '-100');
    }

    /** A round of the Worker's cron. */
    private function cron(mixed $report = null): void
    {
        $header = $report === null ? '' : rtrim(strtr(base64_encode(is_string($report) ? $report : json_encode($report)), '+/', '-_'), '=');
        $this->signed('GET', '/inbound/mailboxes', $header)->assertOk()->assertJsonStructure(['mailboxes']);
    }

    private function report(int $pending = 0, int $oldest = 0, int $failed = 0): void
    {
        $this->cron(['pending' => $pending, 'oldest_age' => $oldest, 'failed' => $failed]);
    }

    /** @return list<string> the titles of the messages sent by one run */
    private function watch(): array
    {
        $before = count(Http::recorded());
        $this->artisan('inbound:watch')->assertSuccessful();

        return Http::recorded()->slice($before)->map(fn ($pair) => preg_match('#<b>Receiving: (.*?)</b>#', $pair[0]['text'], $m) ? $m[1] : '?')->values()->all();
    }

    public function test_an_old_worker_without_a_report_is_still_served(): void
    {
        $this->cron();
        $worker = app(WorkerStatus::class);
        $this->assertSame(['connected', null], [$worker->state(), $worker->report()]);

        $this->actingAs($this->owner());
        Livewire::test(InboxHealth::class)->assertSee('does not report what is waiting in R2 yet');
    }

    public function test_an_empty_or_broken_report_does_not_replace_the_last_one(): void
    {
        $this->report(3, 1200, 2);
        $this->travel(1)->minutes();
        foreach ([null, 'bukan json', '[]', ['pending' => -1, 'oldest_age' => 0, 'failed' => 0], ['pending' => '9', 'oldest_age' => 0, 'failed' => 0], ['pending' => 1]] as $bad) {
            $this->cron($bad);
        }
        $this->signed('GET', '/inbound/mailboxes', '%%%')->assertOk();

        $report = app(WorkerStatus::class)->report();
        $this->assertSame([3, 1200, 2], [$report->pending, $report->oldestAge, $report->failed]);
        $this->assertTrue($report->at->equalTo(now()->subMinute()));
    }

    public function test_the_page_shows_the_report_and_marks_an_old_one(): void
    {
        $this->actingAs($this->owner());
        $this->report(3, 1200, 2);
        Livewire::test(InboxHealth::class)->assertSee('Waiting in R2')->assertSee('20 min')->assertDontSee('These R2 numbers are old');

        // The Worker is alive, but its count has failed for a while.
        $this->travel(16)->minutes();
        $this->cron();
        Livewire::test(InboxHealth::class)->assertSee('Connected')->assertSee('These R2 numbers are old');
    }

    public function test_one_message_when_the_worker_goes_silent_and_one_when_it_is_back(): void
    {
        $this->assertSame([], $this->watch()); // never connected is not an outage
        $this->cron();
        $this->travel(15)->minutes();
        $this->assertSame([], $this->watch());
        $this->travel(1)->minutes();
        $this->assertSame(['the Worker is disconnected'], $this->watch());
        $this->travel(3)->hours();
        $this->assertSame([], $this->watch());
        $this->cron();
        $this->assertSame(['the Worker is connected again'], $this->watch());
        $this->assertSame([], $this->watch());
    }

    public function test_one_message_when_mail_is_held_back_and_one_when_it_flows(): void
    {
        $this->report(1, 900);
        $this->assertSame([], $this->watch());
        $this->report(2, 901);
        $this->assertSame(['mail is held back in R2'], $this->watch());
        $this->report(5, 1500);
        $this->assertSame([], $this->watch());

        // Silence is not the all-clear.
        $this->travel(20)->minutes();
        $this->assertSame(['the Worker is disconnected'], $this->watch());
        $this->report();
        $this->assertSame(['the Worker is connected again', 'mail is getting through again'], $this->watch());
        $this->assertSame([], $this->watch());
    }

    public function test_a_message_when_failed_grows(): void
    {
        $this->report(failed: 4); // there before the alerts were on
        $this->assertSame([], $this->watch());
        $this->report(failed: 6);
        $this->assertSame(['mail was set aside in failed/'], $this->watch());
        $this->assertStringContainsString('New: 2. Now in failed/: 6.', Http::recorded()->last()[0]['text']);
        $this->assertSame([], $this->watch());
        $this->report(failed: 5);
        $this->assertSame([], $this->watch());
        $this->report(failed: 6);
        $this->assertSame(['mail was set aside in failed/'], $this->watch());
        $this->report();
        $this->assertSame(['failed/ is empty again'], $this->watch());
        $this->assertSame([], $this->watch());
    }

    public function test_a_message_telegram_did_not_take_is_tried_again(): void
    {
        $this->cron();
        $this->travel(16)->minutes();
        $this->telegramUp = false;
        $this->watch();
        $this->telegramUp = true;
        $this->assertSame(['the Worker is disconnected'], $this->watch());
        $this->assertSame([], $this->watch());
    }

    public function test_without_a_chat_nothing_is_sent_and_nothing_is_saved_up(): void
    {
        $this->report(failed: 1);
        $this->watch();
        Setting::put('alert_telegram_chat_id', null);
        $this->report(failed: 9);
        $this->assertSame([], $this->watch());

        Setting::put('alert_telegram_chat_id', '-100');
        $this->assertSame([], $this->watch());
        $this->travel(16)->minutes();
        $this->assertSame(['the Worker is disconnected'], $this->watch());
    }

    public function test_messages_hold_numbers_and_a_link_only(): void
    {
        $this->mailbox('info@uns.test');
        $this->received($this->fixture('sederhana'));
        $this->report(2, 3600);
        $this->watch();

        $request = Http::recorded()->last()[0];
        $this->assertSame('-100', $request['chat_id']);
        $this->assertSame("<b>Receiving: mail is held back in R2</b>\nWorker: Built-in Worker\nWaiting: 2. The oldest has waited 1 h.\n<a href=\"".route('inbox-health').'">Open Inbox health</a>', $request['text']);
    }

    public function test_the_chat_is_set_on_the_settings_page(): void
    {
        $this->actingAs($this->owner());
        Livewire::test(Settings::class)->assertSet('alert_telegram_chat_id', '-100')
            ->set('alert_telegram_chat_id', 'bukan id')->call('saveInbox')->assertHasErrors('alert_telegram_chat_id')
            ->set('alert_telegram_chat_id', ' @operasi ')->call('saveInbox')->assertHasNoErrors();
        $this->assertSame('@operasi', Setting::get('alert_telegram_chat_id'));

        Livewire::test(Settings::class)->set('alert_telegram_chat_id', '')->call('saveInbox')->assertHasNoErrors();
        $this->assertNull(Setting::get('alert_telegram_chat_id'));
    }
}
