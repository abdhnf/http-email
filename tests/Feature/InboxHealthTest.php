<?php

namespace Tests\Feature;

use App\Inbound\InboxStats;
use App\Inbound\WorkerStatus;
use App\Livewire\InboxHealth;
use App\Livewire\Overview;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboxHealthTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
    }

    private function inbound(Mailbox $box, array $attrs = []): InboundEmail
    {
        $id = (string) Str::uuid();
        $email = InboundEmail::create($attrs + [
            'id' => $id, 'mailbox_id' => $box->id, 'envelope_from' => 'rahasia@pengirim.test', 'envelope_to' => $box->address,
            'from_email' => 'rahasia@pengirim.test', 'from_name' => 'Pengirim Rahasia', 'subject' => 'Subjek Rahasia', 'snippet' => 'Isi Rahasia',
            'raw_path' => "inbound/{$id}.eml", 'raw_size' => 1000, 'status' => 'parsed', 'received_at' => now(),
        ]);
        if (isset($attrs['created_at'])) {
            $email->forceFill(['created_at' => $attrs['created_at']])->save();
        }

        return $email;
    }

    private function worker(): WorkerStatus
    {
        return app(WorkerStatus::class);
    }

    public function test_a_signed_request_counts_as_contact_and_a_forged_one_does_not(): void
    {
        $this->signed('GET', '/inbound/mailboxes', secret: 'salah')->assertUnauthorized();
        $this->assertSame(['never', null], [$this->worker()->state(), $this->worker()->lastSeen()]);

        $this->signed('GET', '/inbound/mailboxes')->assertOk();
        $this->assertSame('connected', $this->worker()->state());
        $this->assertTrue($this->worker()->lastSeen()->equalTo(now()));

        $this->travel(10)->minutes();
        $this->signed('GET', '/inbound/mailboxes', secret: 'salah')->assertUnauthorized();
        $this->assertTrue($this->worker()->lastSeen()->equalTo(now()->subMinutes(10)));
    }

    public function test_the_states_of_the_worker(): void
    {
        $this->actingAs($this->owner());
        $see = function (string $text) {
            Livewire::test(InboxHealth::class)->assertSee($text);
            Livewire::test(Overview::class)->assertSee($text);
        };

        // Mail in the database is no proof that the Worker is alive.
        $this->inbound($this->mailbox('info@uns.test'));
        $see('Never connected');

        $this->signed('GET', '/inbound/mailboxes')->assertOk();
        $this->travel(15)->minutes();
        $see('Connected');

        $this->travel(1)->seconds();
        $see('Disconnected');

        config(['mailroute.inbound_secret' => '']);
        $see('Receiving is off');
    }

    public function test_the_contact_survives_clearing_the_cache(): void
    {
        $this->signed('GET', '/inbound/mailboxes')->assertOk();
        $this->artisan('cache:clear');
        $this->assertSame('connected', $this->worker()->state());
    }

    public function test_the_statistics_are_right(): void
    {
        $a = $this->mailbox('a@uns.test');
        $b = $this->mailbox('b@uns.test');
        $fast = $this->inbound($a, ['received_at' => now()->subSeconds(10), 'raw_size' => 3000]);
        $fast->attachments()->createMany([['filename' => 'x', 'path' => 'x', 'size' => 500], ['filename' => 'y', 'path' => 'y', 'size' => 500]]);
        $this->inbound($a, ['received_at' => now()->subSeconds(20), 'is_read' => true, 'auth_results' => 'mx; dmarc = FAIL (p=none)']);
        $this->inbound($a, ['received_at' => now()->subSeconds(30), 'status' => 'failed', 'archived_at' => now(), 'auth_results' => 'mx; dmarc=pass']);
        $this->inbound($b, ['received_at' => now()->subSeconds(300), 'trashed_at' => now(), 'auth_results' => 'mx; xdmarc=fail; dmarc=failure']);
        // Before the period, but still unread and stored.
        $this->inbound($b, ['received_at' => now()->subDays(8), 'created_at' => now()->subDays(8)]);

        $stats = new InboxStats(7);
        $summary = $stats->summary();
        $this->assertSame([4, 25.0, 1500, 25.0, 1, 1], [$summary['received'], $summary['attachments'], $summary['size'], $summary['median'], $summary['failed'], $summary['dmarc']]);
        $this->assertEqualsWithDelta(259.5, $summary['p95'], 0.01);
        $this->assertSame([2, 0, 8000], [InboxStats::unread(), InboxStats::stuck(), InboxStats::storageBytes()]);
        $this->assertSame([['a@uns.test', 3, 1, 1, 1], ['b@uns.test', 1, 1, 0, 0]],
            $stats->mailboxes()->map(fn ($m) => [$m->address, $m->received, $m->unread, $m->unreadable, $m->dmarc])->all());

        $this->actingAs($this->owner());
        Livewire::test(InboxHealth::class)->assertSee('Some mail takes longer than 2 min');
    }

    public function test_the_dmarc_query_agrees_with_the_model(): void
    {
        $box = $this->mailbox('a@uns.test');
        foreach (['dmarc=fail', 'spf=pass; DMARC = Fail (p=reject)', 'dmarc=failed', 'xdmarc=fail', 'dmarc=pass', '', null] as $header) {
            $email = $this->inbound($box, ['auth_results' => $header]);
            $this->assertSame($email->failedDmarc(), InboundEmail::whereKey($email->id)->failedDmarc()->exists(), (string) $header);
        }
    }

    public function test_mail_is_stuck_after_30_minutes(): void
    {
        $this->inbound($this->mailbox('a@uns.test'), ['status' => 'received']);
        $this->travel(30)->minutes();
        $this->assertSame(0, InboxStats::stuck());
        $this->travel(1)->seconds();
        $this->assertSame(1, InboxStats::stuck());
    }

    public function test_volume_is_per_day_or_per_hour_with_empty_slots(): void
    {
        $box = $this->mailbox('a@uns.test');
        $this->inbound($box, ['received_at' => now()->setTime(3, 59)]);
        $this->inbound($box, ['received_at' => now()->subDays(6)->startOfDay()]);
        $this->inbound($box, ['received_at' => now()->subDays(6)->startOfDay()->subSecond()]);

        $this->assertSame([1, 0, 0, 0, 0, 0, 1], array_column((new InboxStats(7))->volume(), 'n'));
        $hours = array_column((new InboxStats(1))->volume(), 'n');
        $this->assertSame([24, 1, 1], [count($hours), array_sum($hours), $hours[3]]);
    }

    public function test_the_page_works_without_any_mail(): void
    {
        $this->actingAs($this->owner());
        foreach ([1, 7, 14, 30, 99] as $range) {
            Livewire::test(InboxHealth::class)->set('range', $range)->assertOk()->assertSee('No mailboxes yet')->assertSee('n/a');
        }
        $this->get('/dashboard')->assertOk()->assertSee('Receiving');
    }

    public function test_only_people_who_manage_mailboxes_can_open_it(): void
    {
        $this->get('/dashboard/inbox/health')->assertRedirect('/login');

        $role = Role::create(['name' => 'Reader', 'permissions' => ['view_dashboard', 'view_inbox']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->get('/dashboard/inbox/health')->assertForbidden();
        Livewire::test(InboxHealth::class)->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('/dashboard/inbox/health');
    }

    public function test_no_subject_sender_or_content_is_shown_and_the_overview_names_no_mailbox(): void
    {
        $owner = $this->owner();
        $box = $this->mailbox('info@uns.test', $owner);
        $this->inbound($box);
        Email::create(['from' => $box->address, 'to' => ['rahasia@pengirim.test'], 'subject' => 'Re: Subjek Rahasia', 'text' => 'x', 'status' => 'sent', 'mailbox_id' => $box->id, 'inbox_mode' => 'reply']);
        $this->actingAs($owner);

        $this->get('/dashboard/inbox/health')->assertOk()->assertSee('info@uns.test')->assertDontSee('Rahasia')->assertDontSee('pengirim.test');
        $this->get('/dashboard')->assertOk()->assertDontSee('info@uns.test')->assertDontSee('Rahasia')->assertDontSee('pengirim.test');
    }
}
