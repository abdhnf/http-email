<?php

namespace Tests\Feature;

use App\Broadcasts\BroadcastLauncher;
use App\Jobs\DispatchBroadcastJob;
use App\Livewire\Broadcasts\Wizard;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Email;
use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BroadcastTest extends TestCase
{
    use RefreshDatabase;

    private function broadcast(array $attrs = []): Broadcast
    {
        return Broadcast::create(array_merge([
            'name' => 'Newsletter',
            'subject' => 'Halo {{ name }}',
            'html' => '<p>Hai {{ name }}, ini untuk {{ company }}.</p>',
            'from' => 'Acme <hello@acme.test>',
            'window' => 300,
        ], $attrs));
    }

    private function contact(string $email, array $attrs = []): Contact
    {
        return Contact::create(array_merge(['email' => $email], $attrs));
    }

    public function test_permissions_split_read_from_write(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));
        $this->get('/dashboard/broadcasts')->assertForbidden();

        $this->actingAs($this->userWithRole('Developer'));
        $this->get('/dashboard/broadcasts')->assertOk();
        $this->get('/dashboard/broadcasts/create')->assertForbidden();

        $this->actingAs($this->owner());
        $this->get('/dashboard/broadcasts/create')->assertOk();
    }

    public function test_launching_freezes_the_audience_and_skips_unsubscribed_contacts(): void
    {
        $this->provider('A');
        $list = ContactList::create(['name' => 'Newsletter']);
        $this->contact('raka@example.test', ['name' => 'Raka'])->lists()->attach($list);
        $this->contact('budi@example.test', ['name' => 'Budi'])->lists()->attach($list);
        $unsubscribed = $this->contact('nope@example.test');
        $unsubscribed->lists()->attach($list);
        $unsubscribed->unsubscribe();

        $broadcast = $this->broadcast(['contact_list_id' => $list->id]);
        app(BroadcastLauncher::class)->start($broadcast);

        $this->assertSame(2, $broadcast->fresh()->total);
        $this->assertSame(
            ['budi@example.test', 'raka@example.test'],
            BroadcastRecipient::orderBy('address')->pluck('address')->all()
        );
    }

    public function test_personalised_email_is_queued_for_each_recipient(): void
    {
        $this->provider('A');
        $this->contact('raka@example.test', ['name' => 'Raka', 'custom' => ['company' => 'Lumen']]);

        $broadcast = $this->broadcast();
        app(BroadcastLauncher::class)->start($broadcast);

        $email = Email::firstOrFail();
        $this->assertSame('raka@example.test', $email->to[0]);
        $this->assertSame('Halo Raka', $email->subject);
        $this->assertStringContainsString('ini untuk Lumen', (string) $email->html);
        $this->assertSame($broadcast->id, $email->broadcast_id);
        $this->assertSame([['name' => 'broadcast', 'value' => $broadcast->id]], $email->tags);
        $this->assertSame('completed', $broadcast->fresh()->status);
        $this->assertSame(1, $broadcast->fresh()->sent);
    }

    public function test_the_unsubscribe_link_and_headers_are_added(): void
    {
        $this->provider('A');
        $contact = $this->contact('raka@example.test', ['name' => 'Raka']);

        $broadcast = $this->broadcast(['html' => '<p>Hai {{ name }}</p>']);
        app(BroadcastLauncher::class)->start($broadcast);

        $email = Email::firstOrFail();
        $url = route('unsubscribe.show', $contact->token);

        // The template had no link, so the compliance footer supplied one.
        $this->assertStringContainsString($url, (string) $email->html);
        $this->assertStringContainsString('Berhenti berlangganan', (string) $email->html);
        $this->assertSame("<{$url}>", $email->headers['List-Unsubscribe']);
        $this->assertSame('List-Unsubscribe=One-Click', $email->headers['List-Unsubscribe-Post']);
    }

    public function test_a_template_link_is_not_duplicated(): void
    {
        $this->provider('A');
        $contact = $this->contact('raka@example.test');
        $url = route('unsubscribe.show', $contact->token);

        $broadcast = $this->broadcast(['html' => '<p>Hai</p><a href="'.e($url).'">unsub</a>']);
        app(BroadcastLauncher::class)->start($broadcast);

        $html = (string) Email::firstOrFail()->html;
        $this->assertSame(1, substr_count($html, $url));
        $this->assertStringNotContainsString('Anda menerima email ini', $html);
    }

    public function test_the_window_bounds_one_dispatch_pass(): void
    {
        $this->provider('A');
        foreach (range(1, 5) as $i) {
            $this->contact("user{$i}@example.test");
        }

        $broadcast = $this->broadcast(['window' => 2]);
        app(BroadcastLauncher::class)->start($broadcast);

        // The sync queue does not chain another pass, so exactly the window went out.
        $this->assertSame(2, Email::count());
        $this->assertSame(2, BroadcastRecipient::where('status', 'sent')->count());
        $this->assertSame('running', $broadcast->fresh()->status);
    }

    public function test_per_minute_caps_a_pass(): void
    {
        $this->provider('A');
        foreach (range(1, 5) as $i) {
            $this->contact("user{$i}@example.test");
        }

        $broadcast = $this->broadcast(['per_minute' => 3]);
        app(BroadcastLauncher::class)->start($broadcast);

        $this->assertSame(3, Email::count());
    }

    public function test_paused_campaign_sends_nothing_new(): void
    {
        $this->provider('A');
        $this->contact('raka@example.test');

        $broadcast = $this->broadcast(['status' => 'running']);
        BroadcastRecipient::create([
            'broadcast_id' => $broadcast->id, 'address' => 'raka@example.test', 'status' => 'pending',
        ]);

        app(BroadcastLauncher::class)->pause($broadcast);
        DispatchBroadcastJob::dispatch($broadcast->id);

        $this->assertSame(0, Email::count());
        $this->assertSame('pending', BroadcastRecipient::firstOrFail()->status);
    }

    public function test_cancel_stops_queued_work(): void
    {
        $this->provider('A');
        $broadcast = $this->broadcast(['status' => 'running']);
        BroadcastRecipient::create(['broadcast_id' => $broadcast->id, 'address' => 'a@example.test', 'status' => 'pending']);

        $email = Email::create([
            'from' => 'x@example.test', 'to' => ['b@example.test'], 'subject' => 's',
            'html' => '<p>x</p>', 'status' => 'queued', 'broadcast_id' => $broadcast->id,
        ]);
        BroadcastRecipient::create([
            'broadcast_id' => $broadcast->id, 'address' => 'b@example.test',
            'status' => 'queued', 'email_id' => $email->id,
        ]);

        app(BroadcastLauncher::class)->cancel($broadcast);

        $this->assertSame('canceled', $broadcast->fresh()->status);
        $this->assertSame(0, BroadcastRecipient::whereIn('status', ['pending', 'queued'])->count());
        $this->assertSame('canceled', $email->fresh()->status);
    }

    public function test_a_contact_that_unsubscribes_after_the_snapshot_is_skipped(): void
    {
        $this->provider('A');
        $contact = $this->contact('raka@example.test');

        $broadcast = $this->broadcast(['status' => 'running']);
        BroadcastRecipient::create([
            'broadcast_id' => $broadcast->id, 'contact_id' => $contact->id,
            'address' => $contact->email, 'token' => $contact->token, 'status' => 'pending',
        ]);

        $contact->unsubscribe();
        DispatchBroadcastJob::dispatch($broadcast->id);

        $this->assertSame(0, Email::count());
        $this->assertSame('skipped', BroadcastRecipient::firstOrFail()->status);
    }

    public function test_reconcile_copies_the_email_outcome_and_resets_stale_claims(): void
    {
        $this->provider('A');
        $broadcast = $this->broadcast(['status' => 'running']);

        $sentMail = Email::create([
            'from' => 'x@example.test', 'to' => ['a@example.test'], 'subject' => 's', 'html' => '<p>x</p>', 'status' => 'sent',
        ]);
        BroadcastRecipient::create([
            'broadcast_id' => $broadcast->id, 'address' => 'a@example.test',
            'status' => 'queued', 'email_id' => $sentMail->id,
        ]);

        $stale = BroadcastRecipient::create([
            'broadcast_id' => $broadcast->id, 'address' => 'b@example.test', 'status' => 'queued',
        ]);
        $stale->forceFill(['queued_at' => now()->subMinutes(10)])->save();

        DispatchBroadcastJob::dispatch($broadcast->id);

        $this->assertSame('sent', BroadcastRecipient::where('address', 'a@example.test')->firstOrFail()->status);
        // The stale claim went back to pending and was sent in the same pass.
        $this->assertNotNull(BroadcastRecipient::where('address', 'b@example.test')->firstOrFail()->email_id);
    }

    public function test_a_scheduled_campaign_waits_for_the_tick(): void
    {
        $this->provider('A');
        $this->contact('raka@example.test');

        $broadcast = $this->broadcast(['scheduled_at' => now()->addHour()]);
        app(BroadcastLauncher::class)->start($broadcast);

        $this->assertSame('scheduled', $broadcast->fresh()->status);
        $this->assertSame(0, Email::count());

        $broadcast->forceFill(['scheduled_at' => now()->subMinute()])->save();
        $this->artisan('broadcasts:tick')->assertSuccessful();

        $this->assertSame('completed', $broadcast->fresh()->status);
        $this->assertSame(1, Email::count());
    }

    public function test_the_wizard_creates_and_starts_a_campaign(): void
    {
        $this->actingAs($this->owner());
        $this->provider('A');
        $list = ContactList::create(['name' => 'Newsletter']);
        $this->contact('raka@example.test', ['name' => 'Raka'])->lists()->attach($list);
        $template = Template::create([
            'name' => 'Sapaan', 'subject' => 'Halo {{ name }}',
            'html' => '<p>Hai {{ name }}</p>', 'channel' => 'email',
        ]);

        Livewire::test(Wizard::class)
            ->set('form.name', 'Kampanye Uji')
            ->set('form.list_id', $list->id)
            ->call('next')
            ->assertSet('step', 2)
            ->set('form.template_id', $template->id)
            ->set('form.from', 'Acme <hello@acme.test>')
            ->call('next')
            ->assertSet('step', 3)
            ->call('next')
            ->assertSet('step', 4)
            ->call('start');

        $broadcast = Broadcast::firstOrFail();
        $this->assertSame('Kampanye Uji', $broadcast->name);
        $this->assertSame($template->id, $broadcast->template_id);
        $this->assertSame('<p>Hai {{ name }}</p>', $broadcast->html);
        $this->assertSame(1, Email::count());
        $this->assertStringContainsString('Hai Raka', (string) Email::firstOrFail()->html);
    }

    public function test_the_wizard_refuses_an_empty_audience(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Wizard::class)
            ->set('form.name', 'Kosong')
            ->call('next')
            ->assertHasErrors(['form.list_id'])
            ->assertSet('step', 1);
    }

    public function test_the_broadcast_pages_render(): void
    {
        $this->actingAs($this->owner());
        $broadcast = $this->broadcast();

        $this->get('/dashboard/broadcasts')->assertOk()->assertSee('Newsletter');
        $this->get("/dashboard/broadcasts/{$broadcast->id}")->assertOk()->assertSee('Newsletter');
        $this->get('/dashboard/broadcasts/create')->assertOk()->assertSee('New broadcast');
    }

    public function test_a_later_pass_completes_the_campaign_after_the_emails_settle(): void
    {
        $this->provider('A');
        $broadcast = $this->broadcast(['status' => 'running']);

        $email = Email::create([
            'from' => 'x@example.test', 'to' => ['a@example.test'], 'subject' => 's',
            'html' => '<p>x</p>', 'status' => 'sent',
        ]);
        BroadcastRecipient::create([
            'broadcast_id' => $broadcast->id, 'address' => 'a@example.test',
            'status' => 'queued', 'email_id' => $email->id,
        ]);

        DispatchBroadcastJob::dispatch($broadcast->id);

        $broadcast->refresh();
        $this->assertSame('sent', BroadcastRecipient::firstOrFail()->status);
        $this->assertSame('completed', $broadcast->status);
        $this->assertSame(1, $broadcast->sent);
        $this->assertSame(100, $broadcast->progressPercent());
    }

    public function test_the_wizard_inserts_variables_into_the_selected_field(): void
    {
        $this->actingAs($this->owner());
        \App\Models\Contact::create(['email' => 'raka@example.test', 'custom' => ['kota' => 'Bandung']]);

        Livewire::test(Wizard::class)
            ->set('form.subject', 'Halo')
            ->call('setTarget', 'subject')
            ->call('insert', 'name')
            ->assertSet('form.subject', 'Halo {{ name }}')
            ->call('setTarget', 'html')
            ->assertViewHas('customKeys', fn (array $keys) => in_array('kota', $keys, true))
            ->call('insert', 'kota')
            ->assertSet('form.html', fn (string $html) => str_contains($html, '{{ kota }}'));
    }

    public function test_the_wizard_opens_a_full_size_preview(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Wizard::class)
            ->set('form.subject', 'Halo {{ name }}')
            ->call('openPreview')
            ->assertSet('showPreview', true)
            ->assertSee('Preview email');
    }

    public function test_the_review_step_groups_the_details_into_bento_cards(): void
    {
        $this->actingAs($this->owner());
        $list = ContactList::create(['name' => 'Newsletter']);
        $this->contact('raka@example.test', ['name' => 'Raka'])->lists()->attach($list);

        Livewire::test(Wizard::class)
            ->set('form.name', 'Bento Uji')
            ->set('form.list_id', $list->id)
            ->call('next')
            ->set('form.from', 'Acme <hello@acme.test>')
            ->set('form.subject', 'Halo {{ name }}')
            ->set('form.text', 'Halo {{ name }}')
            ->call('next')
            ->set('form.per_minute', '60')
            ->call('next')
            ->assertSet('step', 4)
            ->assertSee('Bento Uji')
            ->assertSee('Identitas pengirim')
            ->assertSee('Konten & target')
            ->assertSee('Teknis pengiriman')
            ->assertSee('Semua berstatus berlangganan')
            ->assertSee('HTML + versi teks')
            ->assertSee('60 email')
            ->assertSee('Kirim sekarang')
            ->assertSeeHtml('bg-accent');
    }

    public function test_the_review_step_shows_a_scheduled_delivery(): void
    {
        $this->actingAs($this->owner());
        $list = ContactList::create(['name' => 'Newsletter']);
        $this->contact('raka@example.test')->lists()->attach($list);
        $at = now()->addDays(2)->setTime(9, 0);

        Livewire::test(Wizard::class)
            ->set('form.name', 'Terjadwal')
            ->set('form.list_id', $list->id)
            ->call('next')
            ->set('form.from', 'Acme <hello@acme.test>')
            ->set('form.subject', 'Halo')
            ->call('next')
            ->set('form.schedule_mode', 'later')
            ->set('form.scheduled_at', $at->format('Y-m-d\TH:i'))
            ->call('next')
            ->assertSet('step', 4)
            ->assertSee('Dijadwalkan')
            ->assertSee($at->format('d M Y, H:i'))
            ->assertDontSee('Kirim sekarang');
    }
}
