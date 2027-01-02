<?php

namespace Tests\Feature;

use App\Inbound\InboxStats;
use App\Inbound\ReplyComposer;
use App\Jobs\SendEmailJob;
use App\Livewire\Broadcasts\Wizard;
use App\Livewire\Compose;
use App\Livewire\Emails\Show as EmailPage;
use App\Livewire\Inbox\Show;
use App\Livewire\Overview;
use App\Livewire\Providers;
use App\Models\ApiKey;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Email;
use App\Models\Role;
use App\Models\User;
use App\Support\Clock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

/** The other tests run with MAILROUTE_TIMEZONE=UTC. Here people see WIB while everything stays stored in UTC. */
class DisplayTimezoneTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mailroute.display_timezone' => 'Asia/Jakarta']);
        // 01:30 on 21 December in Jakarta.
        $this->travelTo('2026-12-20 18:30:00');
    }

    private function email(string $createdAt, array $attrs = []): Email
    {
        $email = Email::create(['from' => 'a@acme.test', 'to' => ['b@example.com'], 'subject' => 'Hi', 'text' => 'x', 'status' => 'sent'] + $attrs);
        Email::whereKey($email->id)->update(['created_at' => $createdAt]);

        return $email->fresh();
    }

    public function test_the_database_session_is_utc_whatever_the_server_is_set_to(): void
    {
        $this->assertSame('UTC', DB::selectOne('show timezone')->TimeZone);
        $this->assertSame('UTC', config('app.timezone'));
    }

    public function test_a_time_chosen_in_a_form_is_wib_and_stored_as_utc(): void
    {
        Queue::fake();
        $this->actingAs($this->owner());

        Livewire::test(Compose::class)->assertSee('01:30 WIB')->assertSeeHtml("now: '2026-12-21T01:30'")
            ->set('from', 'a@acme.test')->set('to', 'b@example.com')->set('subject', 'Hi')->set('html', '<p>Hi</p>')
            ->set('scheduleAt', 'not a date')->call('send')->assertHasErrors('scheduleAt')
            ->set('scheduleAt', '2026-12-21T09:00')->call('send')->assertHasNoErrors();

        $email = Email::sole();
        $this->assertSame('scheduled', $email->status);
        $this->assertSame('2026-12-21 02:00:00', $email->getRawOriginal('scheduled_at'));
        Queue::assertPushed(SendEmailJob::class, fn ($job) => $job->delay->equalTo('2026-12-21 02:00:00'));
        Livewire::test(EmailPage::class, ['email' => $email])
            ->assertSee('Scheduled for 21 Dec 2026, 09:00 WIB')->assertSee('21 Dec 2026, 01:30:00 WIB');
    }

    public function test_a_broadcast_is_scheduled_in_wib(): void
    {
        Queue::fake();
        $this->actingAs($this->owner());
        $list = ContactList::create(['name' => 'Newsletter']);
        Contact::create(['email' => 'raka@example.test', 'status' => 'subscribed'])->lists()->attach($list);

        Livewire::test(Wizard::class)->assertSet('form.name', 'Broadcast 21 Dec 2026')
            ->set('form.list_id', $list->id)->call('next')
            ->set('form.from', 'Acme <hello@acme.test>')->set('form.subject', 'Halo')->call('next')
            // 01:00 has just passed in Jakarta, though it is still to come in UTC.
            ->set('form.schedule_mode', 'later')->set('form.scheduled_at', '2026-12-21T01:00')->call('next')->assertHasErrors('form.scheduled_at')
            ->set('form.scheduled_at', '2026-12-21T09:00')->call('next')->assertSee('21 Dec 2026, 09:00 WIB')
            ->call('start')->assertHasNoErrors();

        $this->assertSame('2026-12-21 02:00:00', Broadcast::sole()->getRawOriginal('scheduled_at'));
    }

    public function test_the_api_keeps_the_offset_of_a_date_and_reads_others_as_utc(): void
    {
        Queue::fake();
        [, $token] = ApiKey::generate('Test', 'full_access');

        foreach (['2026-12-21T09:00:00+07:00' => '02:00:00', '2026-12-21T09:00:00Z' => '09:00:00', '2026-12-21 09:00' => '09:00:00'] as $given => $stored) {
            $id = $this->withToken($token)->postJson('/emails', ['from' => 'a@acme.test', 'to' => 'b@example.com', 'subject' => 'Hi', 'text' => 'x', 'scheduled_at' => $given])->assertOk()->json('id');
            $this->assertSame("2026-12-21 {$stored}", Email::find($id)->getRawOriginal('scheduled_at'), $given);
        }
    }

    public function test_days_and_hours_of_the_charts_follow_wib(): void
    {
        $this->actingAs($this->owner());
        $this->email('2026-12-20 16:59:00');
        $this->email('2026-12-20 17:01:00');
        $this->email('2026-12-20 18:10:00');

        $today = Livewire::test(Overview::class, ['range' => 1])->set('range', 1);
        $this->assertSame([1, 1], $today->viewData('days')->take(2)->pluck('sent')->all());
        $this->assertSame(2, $today->viewData('sent'));
        $week = $today->set('range', 7)->viewData('days');
        $this->assertSame(['Sun, 20 Dec' => 1, 'Mon, 21 Dec' => 2], $week->take(-2)->pluck('sent', 'date')->all());
    }

    public function test_received_mail_is_counted_per_day_in_wib(): void
    {
        $this->mailbox('info@uns.test');
        $email = $this->received($this->fixture('sederhana'));
        foreach (['2026-12-20 16:59:00' => 0, '2026-12-20 17:01:00' => 1] as $at => $today) {
            $email->forceFill(['received_at' => $at])->save();
            $this->assertSame($today, (new InboxStats(1))->received(), $at);
            $this->assertSame([1 - $today, $today], array_slice(array_column((new InboxStats(7))->volume(), 'n'), -2), $at);
        }
        $this->assertSame(1, (new InboxStats(1))->volume()[0]['n']);
    }

    public function test_the_inbox_shows_wib_and_quoted_mail_the_offset(): void
    {
        $member = User::factory()->create(['role_id' => Role::create(['name' => 'Inbox', 'permissions' => ['view_inbox']])->id]);
        $box = $this->mailbox('info@uns.test', $member);
        $email = $this->received($this->fixture('sederhana'));
        $email->forceFill(['received_at' => '2026-12-20 18:10:00'])->save();

        Livewire::actingAs($member)->test(Show::class, ['thread' => $email->thread->uuid])->assertSee('21 Dec 2026, 01:10 WIB')->assertDontSee('UTC');

        $input = ['to' => ['budi@pengirim.test'], 'cc' => [], 'subject' => 'Re', 'body' => '<p>Ya</p>', 'quote' => true];
        $reply = app(ReplyComposer::class)->send($email->fresh(), $member, 'reply', $input);
        $this->assertStringContainsString('On 21 Dec 2026, 01:10 +0700, ', $reply->text);
        $forward = app(ReplyComposer::class)->send($email->fresh(), $member, 'forward', $input);
        $this->assertStringContainsString('Date: 21 Dec 2026, 01:10 +0700', $forward->text);
    }

    public function test_provider_limits_still_reset_at_midnight_utc(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Providers::class)->assertSee('daily limits at 07:00 WIB (00:00 UTC)');
    }

    public function test_another_zone_can_be_chosen(): void
    {
        config(['mailroute.display_timezone' => 'Asia/Makassar']);

        $this->assertSame('21 Dec 2026, 02:30 WITA', Clock::show(now()));
        $this->assertSame('2026-12-21 01:00:00', Clock::read('2026-12-21T09:00')->format('Y-m-d H:i:s'));
    }
}
