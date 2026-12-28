<?php

namespace Tests\Feature;

use App\Inbound\Telegram;
use App\Inbound\WorkerStatus;
use App\Livewire\InboundWorkers;
use App\Livewire\InboxHealth;
use App\Livewire\Mailboxes;
use App\Livewire\Overview;
use App\Models\InboundEmail;
use App\Models\InboundWorker;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboundWorkersTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private InboundWorker $a;

    private InboundWorker $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 12:00:00');
        $this->a = $this->addWorker('Kampus', ['a.test', 'sub.a.test']);
        $this->b = $this->addWorker('Yayasan', ['b.test']);
    }

    private function cron(?InboundWorker $worker, int $pending = 0, int $oldest = 0, int $failed = 0): void
    {
        $header = rtrim(strtr(base64_encode(json_encode(['pending' => $pending, 'oldest_age' => $oldest, 'failed' => $failed])), '+/', '-_'), '=');
        $this->actingAsWorker($worker)->signed('GET', '/inbound/mailboxes', $header)->assertOk();
    }

    private function statusOf(?InboundWorker $worker): WorkerStatus
    {
        return new WorkerStatus($worker?->fresh());
    }

    private function alertsOn(): void
    {
        Http::fake(fn () => Http::response(['ok' => true]));
        Telegram::storeToken('123:abc');
        Setting::put('alert_telegram_chat_id', '-100');
    }

    /** @return list<string> "worker: title" of the messages sent by one run */
    private function watch(): array
    {
        $before = count(Http::recorded());
        $this->artisan('inbound:watch')->assertSuccessful();

        return Http::recorded()->slice($before)
            ->map(fn ($pair) => preg_match('#<b>Receiving: (.*?)</b>\nWorker: (.*)#', $pair[0]['text'], $m) ? "{$m[2]}: {$m[1]}" : '?')->values()->all();
    }

    public function test_unknown_disabled_and_wrongly_signed_get_the_same_answer(): void
    {
        $this->b->forceFill(['is_active' => false])->save();
        $answers = [];
        foreach ([['wk_'.str_repeat('x', 16), 'apa saja'], [$this->b->public_id, $this->b->secret], [$this->a->public_id, $this->b->secret], [$this->a->public_id, 'test-secret'], ["\xff\x00", 'test-secret']] as [$id, $secret]) {
            $this->inboundWorkerId = $id;
            $response = $this->signed('GET', '/inbound/mailboxes', secret: $secret)->assertUnauthorized();
            $answers[] = $response->getContent();
        }
        $this->assertCount(1, array_unique($answers));
        $this->assertNull($this->a->fresh()->last_seen_at);
        $this->assertNull($this->b->fresh()->last_seen_at);

        // The secret of a Worker is no use without its ID either.
        $this->inboundWorkerId = null;
        $this->signed('GET', '/inbound/mailboxes', secret: $this->a->secret)->assertUnauthorized();
    }

    public function test_workers_receive_without_the_secret_in_env(): void
    {
        config(['mailroute.inbound_secret' => '']);
        $this->mailbox('info@a.test');
        $this->actingAsWorker($this->a)->deliver('x', 'info@a.test')->assertStatus(202);

        $this->inboundWorkerId = null;
        $this->signed('GET', '/inbound/mailboxes', secret: '')->assertStatus(503);
    }

    public function test_a_worker_sees_and_delivers_to_its_own_domains_only(): void
    {
        foreach (['info@a.test', 'info@sub.a.test', 'info@b.test', 'info@xa.test'] as $address) {
            $this->mailbox($address);
        }

        $this->actingAsWorker($this->a)->signed('GET', '/inbound/mailboxes')->assertExactJson(['mailboxes' => ['info@a.test', 'info@sub.a.test']]);
        $this->actingAsWorker($this->b)->signed('GET', '/inbound/mailboxes')->assertExactJson(['mailboxes' => ['info@b.test']]);

        $this->deliver('x', 'info@a.test')->assertNotFound()->assertJson(['name' => 'mailbox_not_found']);
        $this->deliver('x', 'info@xa.test')->assertNotFound();
        $this->assertSame(0, InboundEmail::count());

        $id = $this->deliver('x', 'Info+tag@B.test')->assertStatus(202)->json('id');
        $this->assertSame($this->b->id, InboundEmail::find($id)->inbound_worker_id);
    }

    public function test_a_worker_without_an_id_works_as_before(): void
    {
        $this->mailbox('info@a.test');
        $this->mailbox('info@c.test');

        $this->signed('GET', '/inbound/mailboxes')->assertExactJson(['mailboxes' => ['info@a.test', 'info@c.test']]);
        $id = $this->deliver('x', 'info@a.test')->assertStatus(202)->json('id');
        $email = InboundEmail::find($id);
        $this->assertNull($email->inbound_worker_id);
        $this->assertSame("inbound/2026/12/{$id}.eml", $email->raw_path);
    }

    public function test_a_delivery_id_of_another_worker_is_not_a_repeat(): void
    {
        $this->mailbox('info@a.test');
        $this->mailbox('info@b.test');
        $id = (string) Str::uuid();

        $this->actingAsWorker($this->a)->deliver('dari a', 'info@a.test', ['delivery_id' => $id])->assertStatus(202);
        $this->deliver('dari a', 'info@a.test', ['delivery_id' => $id])->assertOk()->assertJson(['duplicate' => true]);

        // 422 makes the Worker keep its copy in failed/.
        $this->actingAsWorker($this->b)->deliver('dari b', 'info@b.test', ['delivery_id' => $id])->assertStatus(422)->assertJson(['name' => 'delivery_id_taken']);
        $this->actingAsWorker(null)->deliver('bawaan', 'info@a.test', ['delivery_id' => $id])->assertStatus(422);

        $this->assertSame(1, InboundEmail::count());
        $this->assertSame('dari a', Storage::disk('local')->get(InboundEmail::find($id)->raw_path));
    }

    public function test_two_deliveries_with_one_id_at_the_same_time(): void
    {
        $this->mailbox('info@a.test');
        $box = $this->mailbox('info@b.test');
        $id = (string) Str::uuid();

        // The other Worker gets its row in between the check and the insert.
        InboundEmail::creating(function (InboundEmail $email) use ($box, $id) {
            if ($email->inbound_worker_id === $this->a->id) {
                Storage::disk('local')->put("inbound/2026/12/w{$this->b->id}-{$id}.eml", 'dari b');
                DB::table('inbound_emails')->insert(['id' => $id, 'mailbox_id' => $box->id, 'inbound_worker_id' => $this->b->id, 'envelope_from' => '', 'envelope_to' => 'info@b.test',
                    'raw_path' => "inbound/2026/12/w{$this->b->id}-{$id}.eml", 'raw_size' => 6, 'status' => 'received', 'received_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $response = $this->actingAsWorker($this->a)->deliver('dari a', 'info@a.test', ['delivery_id' => $id]);
        $this->assertFalse($response->isSuccessful());
        $this->assertSame('dari b', Storage::disk('local')->get("inbound/2026/12/w{$this->b->id}-{$id}.eml"));
        Storage::disk('local')->assertMissing("inbound/2026/12/w{$this->a->id}-{$id}.eml");
    }

    public function test_reports_do_not_overwrite_each_other(): void
    {
        $this->cron($this->a, 3, 1200, 2);
        $this->travel(1)->minutes();
        $this->cron($this->b, 0, 0, 7);
        $this->cron(null, 1, 60, 0);

        $this->assertSame([3, 2], [$this->statusOf($this->a)->report()->pending, $this->statusOf($this->a)->report()->failed]);
        $this->assertSame([0, 7], [$this->statusOf($this->b)->report()->pending, $this->statusOf($this->b)->report()->failed]);
        $this->assertSame([1, 0], [$this->statusOf(null)->report()->pending, $this->statusOf(null)->report()->failed]);
        $this->assertTrue($this->statusOf($this->a)->lastSeen()->equalTo(now()->subMinute()));
        $this->assertTrue($this->statusOf($this->b)->lastSeen()->equalTo(now()));
    }

    public function test_only_the_silent_worker_is_reported(): void
    {
        $this->alertsOn();
        $this->cron($this->a);
        $this->cron($this->b);
        $this->cron(null);
        $this->assertSame([], $this->watch());

        $this->travel(16)->minutes();
        $this->cron($this->b, 4, 2000);
        $this->cron(null);
        $this->assertSame(['Kampus: the Worker is disconnected', 'Yayasan: mail is held back in R2'], $this->watch());
        $this->assertSame([], $this->watch());

        $this->cron($this->a);
        $this->assertSame(['Kampus: the Worker is connected again'], $this->watch());
        $this->cron($this->b);
        $this->assertSame(['Yayasan: mail is getting through again'], $this->watch());
    }

    public function test_a_disabled_worker_is_silent_and_starts_afresh(): void
    {
        $this->alertsOn();
        $this->cron($this->a);
        $this->travel(16)->minutes();
        $this->assertSame(['Kampus: the Worker is disconnected'], $this->watch());

        $this->actingAs($this->owner());
        Livewire::test(InboundWorkers::class)->call('disable', $this->a->id);
        $this->assertSame([], $this->watch());
        $this->assertNull($this->a->fresh()->alert_state);

        Livewire::test(InboundWorkers::class)->call('enable', $this->a->id);
        $this->assertSame([], $this->watch());
        $this->assertSame('never', $this->statusOf($this->a)->state());
        $this->cron($this->a);
        $this->assertSame([], $this->watch());
    }

    public function test_a_new_secret_leaves_the_old_one_and_other_workers_alone(): void
    {
        $this->actingAs($this->owner());
        $old = $this->a->secret;
        $ok = fn (InboundWorker $w, string $secret) => $this->actingAsWorker($w)->signed('GET', '/inbound/mailboxes', secret: $secret)->isOk();
        $this->assertTrue($ok($this->a, $old));

        $page = Livewire::test(InboundWorkers::class)->call('renewSecret', $this->a->id);
        $first = $page->get('issued')['secret'];
        $page->call('closeIssued')->assertDontSee($first)->assertSee('does not use the new secret yet');
        $this->assertNotSame($old, $first);
        $this->assertTrue($ok($this->a, $old));

        // Lost the new secret before the Worker had it: the one in use must survive another round.
        $second = $page->call('renewSecret', $this->a->id)->get('issued')['secret'];
        $this->assertSame([true, false, true], [$ok($this->a, $old), $ok($this->a, $first), $ok($this->a, $second)]);
        $page->call('closeIssued')->assertSee('The new secret is in use');

        $page->call('forgetPreviousSecret', $this->a->id)->assertDontSee('The new secret is in use');
        $this->assertSame([false, true, true], [$ok($this->a, $old), $ok($this->a, $second), $ok($this->b, $this->b->secret)]);
    }

    public function test_adding_a_worker_shows_its_secret_once_and_stores_it_encrypted(): void
    {
        $this->actingAs($this->owner());
        $page = Livewire::test(InboundWorkers::class)->call('create')
            ->set('name', ' Cabang ')->set('domains', "@C.test\n d.test., c.test")->call('save')->assertHasNoErrors()->assertSet('showForm', false);

        $worker = InboundWorker::where('name', 'Cabang')->firstOrFail();
        $secret = $page->get('issued')['secret'];
        $this->assertSame(['c.test', 'd.test'], $worker->domains);
        $this->assertSame($secret, $worker->secret);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $secret);
        $this->assertStringNotContainsString($secret, (string) DB::table('inbound_workers')->where('id', $worker->id)->value('secret'));
        $page->assertSee($secret)->assertSee($worker->public_id);
        $page->call('closeIssued')->assertDontSee($secret);
        $this->get('/dashboard/inbox/workers')->assertOk()->assertSee($worker->public_id)->assertDontSee($secret);
        $this->assertArrayNotHasKey('secret', $worker->toArray());

        $this->actingAsWorker($worker)->signed('GET', '/inbound/mailboxes')->assertOk();
    }

    public function test_the_form_refuses_what_is_not_a_domain(): void
    {
        $this->actingAs($this->owner());
        $page = Livewire::test(InboundWorkers::class)->call('create');
        $page->call('save')->assertHasErrors(['name', 'domains']);
        foreach (['info@c.test', 'localhost', '*.c.test', 'c_d.test', '-c.test', ' , '] as $bad) {
            $page->set('name', 'Baru')->set('domains', $bad)->call('save')->assertHasErrors('domains');
        }
        $page->set('name', 'Kampus')->set('domains', 'c.test')->call('save')->assertHasErrors('name');
        $this->assertSame(2, InboundWorker::count());
    }

    public function test_a_domain_has_one_active_worker(): void
    {
        $this->actingAs($this->owner());
        $page = Livewire::test(InboundWorkers::class)
            ->call('edit', $this->b->id)->assertSet('domains', 'b.test')->set('domains', "b.test\na.test")->call('save')->assertHasErrors('domains')->assertSee('a.test already belongs to Kampus');
        $this->assertSame(['b.test'], $this->b->fresh()->domains);

        // Free once the other one is disabled, which then cannot come back with it.
        $page->call('disable', $this->a->id)->call('save')->assertHasNoErrors();
        $page->call('enable', $this->a->id)->assertDispatched('toast', type: 'error');
        $this->assertFalse($this->a->fresh()->is_active);

        $page->call('edit', $this->b->id)->set('domains', 'b.test')->call('save')->assertHasNoErrors();
        $page->call('enable', $this->a->id);
        $this->assertTrue($this->a->fresh()->is_active);
    }

    public function test_the_page_needs_the_settings_permission(): void
    {
        $role = Role::create(['name' => 'Pengelola mailbox', 'permissions' => ['manage_mailboxes', 'view_dashboard']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->get('/dashboard/inbox/workers')->assertForbidden();
        Livewire::test(InboundWorkers::class)->assertForbidden();
        $this->get('/dashboard/inbox/health')->assertOk()->assertSee('Kampus')->assertDontSee('Manage Workers');

        $role->update(['permissions' => ['manage_settings']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));
        $this->get('/dashboard/inbox/workers')->assertOk()->assertSee('Kampus');
    }

    public function test_health_shows_every_worker_and_the_overview_the_worst(): void
    {
        $this->actingAs($this->owner());
        $this->cron($this->a, 3, 1200);
        $this->cron($this->b);
        $this->cron(null);
        Livewire::test(Overview::class)->assertSee('Connected')->assertSee('all 3 Workers');
        Livewire::test(InboxHealth::class)->assertSeeInOrder(['Built-in Worker', 'Kampus', 'a.test, sub.a.test', '20 min', 'Yayasan']);

        $this->travel(16)->minutes();
        $this->cron($this->b);
        $this->cron(null);
        Livewire::test(Overview::class)->assertSee('Disconnected')->assertSee('1 of 3 Workers');

        $this->a->forceFill(['is_active' => false])->save();
        Livewire::test(Overview::class)->assertDontSee('Disconnected')->assertSee('all 2 Workers');
        Livewire::test(InboxHealth::class)->assertSee('Disabled')->assertDontSee('20 min');

        // Retired: only the Workers with an ID are left.
        config(['mailroute.inbound_secret' => '']);
        Livewire::test(InboxHealth::class)->assertDontSee('Built-in Worker')->assertDontSee('Receiving is off');
        Livewire::test(Overview::class)->assertSee('Connected');
        $this->b->forceFill(['is_active' => false])->save();
        Livewire::test(Overview::class)->assertSee('Receiving is off');
        Livewire::test(Mailboxes::class)->assertSee('Receiving is off');
    }

    public function test_mailboxes_warn_about_domains_without_a_worker(): void
    {
        $this->actingAs($this->owner());
        $this->mailbox('info@a.test');
        $warning = 'No connected Worker receives mail for this domain yet';

        // Listed, but never in contact: nothing receives this mail yet.
        Livewire::test(Mailboxes::class)->assertSee($warning)->assertSee('Add the domain to a Worker');
        $this->cron($this->a);
        Livewire::test(Mailboxes::class)->assertDontSee($warning)->assertSee('Received by Kampus');

        $this->mailbox('info@c.test');
        Livewire::test(Mailboxes::class)->assertSee($warning);
        $this->cron(null);
        Livewire::test(Mailboxes::class)->assertDontSee($warning)->assertSee('Received by the built-in Worker');

        config(['mailroute.inbound_secret' => '']);
        Livewire::test(Mailboxes::class)->assertSee($warning);
    }

    public function test_unreadable_secrets_are_refused_and_can_be_replaced(): void
    {
        $this->actingAs($this->owner());
        $secret = $this->a->secret;
        DB::table('inbound_workers')->where('id', $this->a->id)->update(['secret' => 'rusak']);

        $this->actingAsWorker($this->b);
        $this->inboundWorkerId = $this->a->public_id;
        $this->signed('GET', '/inbound/mailboxes', secret: $secret)->assertUnauthorized();
        $page = Livewire::test(InboundWorkers::class)->assertSee('The secret cannot be read')->call('renewSecret', $this->a->id);
        $this->signed('GET', '/inbound/mailboxes', secret: $page->get('issued')['secret'])->assertOk();
    }
}
