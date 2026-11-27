<?php

namespace Tests\Feature;

use App\Livewire\Contacts\Index;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\ContactList;
use App\Models\Email;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ContactsBulkTest extends TestCase
{
    use RefreshDatabase;

    public function test_selected_contacts_are_added_to_a_list(): void
    {
        $this->actingAs($this->owner());
        $list = ContactList::create(['name' => 'Newsletter']);
        $a = Contact::create(['email' => 'a@example.test']);
        $b = Contact::create(['email' => 'b@example.test']);

        Livewire::test(Index::class)
            ->call('togglePageSelection', [$a->id, $b->id])
            ->assertSet('selected', [$a->id, $b->id])
            ->set('bulkListId', $list->id)
            ->call('bulkAddToList')
            ->assertSet('selected', []);

        $this->assertSame(2, $list->contacts()->count());
    }

    public function test_selection_toggles_per_row_and_clears_with_filters(): void
    {
        $this->actingAs($this->owner());
        $a = Contact::create(['email' => 'a@example.test']);

        Livewire::test(Index::class)
            ->call('togglePageSelection', [$a->id])
            ->assertSet('selected', [$a->id])
            ->call('togglePageSelection', [$a->id])
            ->assertSet('selected', [])
            ->call('togglePageSelection', [$a->id])
            ->set('search', 'a@')
            ->assertSet('selected', []);
    }

    public function test_bulk_unsubscribe_skips_people_who_already_left(): void
    {
        $this->actingAs($this->owner());
        $a = Contact::create(['email' => 'a@example.test']);
        $b = Contact::create(['email' => 'b@example.test']);
        $b->unsubscribe();

        Livewire::test(Index::class)
            ->call('togglePageSelection', [$a->id, $b->id])
            ->call('bulkUnsubscribe');

        $this->assertSame('unsubscribed', $a->fresh()->status);
        $this->assertSame('unsubscribed', $b->fresh()->status);
        $this->assertNotNull($a->fresh()->unsubscribed_at);
    }

    public function test_bulk_delete_removes_contacts_and_keeps_list_rows_consistent(): void
    {
        $this->actingAs($this->owner());
        $list = ContactList::create(['name' => 'Newsletter']);
        $a = Contact::create(['email' => 'a@example.test']);
        Contact::create(['email' => 'b@example.test']);
        $a->lists()->attach($list->id);

        Livewire::test(Index::class)
            ->call('togglePageSelection', [$a->id])
            ->call('bulkDelete')
            ->assertSet('selected', []);

        $this->assertSame(1, Contact::count());
        $this->assertSame(0, $list->contacts()->count());
    }

    public function test_adding_to_a_list_requires_a_list(): void
    {
        $this->actingAs($this->owner());
        $a = Contact::create(['email' => 'a@example.test']);

        Livewire::test(Index::class)
            ->call('togglePageSelection', [$a->id])
            ->call('bulkAddToList')
            ->assertHasErrors(['bulkListId']);
    }

    public function test_prune_removes_old_campaigns_imports_and_unsubscribed_contacts(): void
    {
        Storage::fake('local');
        Setting::put('retention_days', 30);
        Setting::put('contact_retention_days', 10);

        $old = Broadcast::create([
            'name' => 'Lama', 'subject' => 's', 'html' => '<p>x</p>', 'from' => 'a@b.test',
            'status' => 'completed', 'finished_at' => now()->subDays(40),
        ]);
        $running = Broadcast::create([
            'name' => 'Jalan', 'subject' => 's', 'html' => '<p>x</p>', 'from' => 'a@b.test',
            'status' => 'running', 'started_at' => now()->subDays(40),
        ]);

        ContactImport::create([
            'filename' => 'imports/lama.csv', 'original_filename' => 'lama.csv', 'format' => 'csv',
            'status' => 'completed',
        ])->forceFill(['created_at' => now()->subDays(40)])->save();
        Storage::disk('local')->put('imports/lama.csv', 'x');
        Storage::disk('local')->put('imports/yatim.csv', 'x');

        $gone = Contact::create(['email' => 'gone@example.test']);
        $gone->forceFill(['status' => 'unsubscribed', 'unsubscribed_at' => now()->subDays(20)])->save();
        $recent = Contact::create(['email' => 'recent@example.test']);
        $recent->forceFill(['status' => 'unsubscribed', 'unsubscribed_at' => now()->subDays(2)])->save();
        $subscribed = Contact::create(['email' => 'stay@example.test']);

        $this->artisan('emails:prune')->assertSuccessful();

        $this->assertNull(Broadcast::find($old->id));
        $this->assertNotNull(Broadcast::find($running->id));
        $this->assertSame(0, ContactImport::count());
        $this->assertFalse(Storage::disk('local')->exists('imports/lama.csv'));
        $this->assertNull(Contact::where('email', 'gone@example.test')->first());
        $this->assertNotNull(Contact::where('email', 'recent@example.test')->first());
        $this->assertNotNull($subscribed->fresh());
    }

    public function test_prune_keeps_unsubscribed_contacts_when_no_retention_is_set(): void
    {
        Setting::put('retention_days', 30);
        Setting::put('contact_retention_days', null);

        $contact = Contact::create(['email' => 'gone@example.test']);
        $contact->forceFill(['status' => 'unsubscribed', 'unsubscribed_at' => now()->subYears(2)])->save();

        $this->artisan('emails:prune')->assertSuccessful();

        $this->assertNotNull($contact->fresh());
    }

    public function test_prune_never_deletes_queued_email(): void
    {
        Setting::put('retention_days', 1);

        $email = Email::create([
            'from' => 'a@b.test', 'to' => ['c@d.test'], 'subject' => 's', 'html' => '<p>x</p>', 'status' => 'queued',
        ]);
        $email->forceFill(['created_at' => now()->subDays(10)])->save();

        $this->artisan('emails:prune')->assertSuccessful();

        $this->assertNotNull($email->fresh());
    }
}
