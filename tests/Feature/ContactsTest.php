<?php

namespace Tests\Feature;

use App\Livewire\Contacts\Index;
use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ContactsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected(): void
    {
        $this->get('/dashboard/contacts')->assertRedirect('/login');
    }

    public function test_viewer_cannot_see_contacts_but_developer_can_read_them(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));
        $this->get('/dashboard/contacts')->assertForbidden();

        $this->actingAs($this->userWithRole('Developer'));
        $this->get('/dashboard/contacts')->assertOk();
        $this->get('/dashboard/contacts/import')->assertForbidden();
        $this->get('/dashboard/contacts/export')->assertOk();
    }

    public function test_owner_can_add_contacts_and_lists(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Index::class)
            ->call('create')
            ->set('form.email', 'Raka@Example.com')
            ->set('form.name', 'Raka Pratama')
            ->call('save')
            ->assertHasNoErrors();

        $contact = Contact::firstOrFail();
        $this->assertSame('raka@example.com', $contact->email);
        $this->assertSame('subscribed', $contact->status);
        $this->assertSame(40, strlen($contact->token));

        Livewire::test(Index::class)
            ->set('showListForm', true)
            ->set('listName', 'Newsletter')
            ->call('createList')
            ->assertHasNoErrors();

        $this->assertSame(1, ContactList::count());
    }

    public function test_the_same_address_cannot_be_added_twice(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'raka@example.com', 'name' => 'Raka']);

        Livewire::test(Index::class)
            ->call('create')
            ->set('form.email', 'RAKA@example.com')
            ->set('form.name', 'Raka lagi')
            ->call('save')
            ->assertHasErrors(['form.email']);

        $this->assertSame(1, Contact::count());
    }

    public function test_unsubscribe_and_resubscribe(): void
    {
        $this->actingAs($this->owner());
        $contact = Contact::create(['email' => 'raka@example.com']);

        Livewire::test(Index::class)->call('toggleStatus', $contact->id);
        $this->assertSame('unsubscribed', $contact->fresh()->status);
        $this->assertNotNull($contact->fresh()->unsubscribed_at);

        Livewire::test(Index::class)->call('toggleStatus', $contact->id);
        $this->assertSame('subscribed', $contact->fresh()->status);
        $this->assertNull($contact->fresh()->unsubscribed_at);
    }

    public function test_export_escapes_spreadsheet_formulas(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'raka@example.com', 'name' => '=HYPERLINK("http://evil.test")']);

        $response = $this->get('/dashboard/contacts/export');
        $response->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('raka@example.com', $csv);
    }

    public function test_the_template_download_is_a_real_spreadsheet(): void
    {
        $this->actingAs($this->owner());

        $response = $this->get(route('contacts.template'));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertStringContainsString('mailroute-kontak-template.xlsx', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_the_csv_template_downloads(): void
    {
        $this->actingAs($this->owner());

        $response = $this->get(route('contacts.template.csv'));
        $response->assertOk();
        $this->assertStringContainsString('email *', $response->streamedContent());
    }

    public function test_contacts_page_renders_the_empty_state(): void
    {
        $this->actingAs($this->owner());

        $this->get('/dashboard/contacts')
            ->assertOk()
            ->assertSee('No contacts yet');
    }
}
