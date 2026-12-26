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
            ->call('openLists')
            ->assertSet('showLists', true)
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

        $this->assertStringContainsString('mailroute-contacts-template.xlsx', (string) $response->headers->get('Content-Disposition'));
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

    public function test_the_import_template_is_offered_on_the_contacts_page(): void
    {
        $this->actingAs($this->owner());

        $this->get('/dashboard/contacts')
            ->assertOk()
            ->assertSee('Import template')
            // Column chips come from the writer, so the page follows the spreadsheet.
            ->assertSee('email *')
            ->assertSee('company')
            ->assertSee('phone')
            ->assertSee(route('contacts.template'), false)
            ->assertSee(route('contacts.template.csv'), false);
    }

    public function test_readers_without_contact_management_do_not_get_the_template_card(): void
    {
        $this->actingAs($this->userWithRole('Developer'));

        $this->get('/dashboard/contacts')
            ->assertOk()
            ->assertDontSee('Import template')
            ->assertDontSee(route('contacts.template'), false);
    }

    public function test_custom_fields_are_edited_from_the_contact_dialog(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Index::class)
            ->call('create')
            ->assertSee('Custom fields')
            ->set('form.email', 'raka@example.com')
            ->set('form.name', 'Raka')
            ->set('customRows', [
                ['key' => 'Kota Asal', 'value' => 'Bandung'],
                ['key' => 'voucher', 'value' => 'PROMO100K'],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $contact = Contact::firstOrFail();
        // Keys are slugged the same way the importer slugs spreadsheet headers.
        // jsonb reorders keys, so compare by key instead of by position.
        $this->assertCount(2, $contact->custom);
        $this->assertSame('Bandung', $contact->custom['kota_asal']);
        $this->assertSame('PROMO100K', $contact->custom['voucher']);

        Livewire::test(Index::class)
            ->call('edit', $contact->id)
            ->assertSet('customRows', fn (array $rows) => collect($rows)
                ->mapWithKeys(fn ($row) => [$row['key'] => $row['value']])
                ->all() == ['kota_asal' => 'Bandung', 'voucher' => 'PROMO100K'])
            // The saved map is whatever the rows say: dropping a row drops the field.
            ->set('customRows', [['key' => 'kota_asal', 'value' => 'Bandung']])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['kota_asal' => 'Bandung'], $contact->fresh()->custom);
    }

    public function test_a_custom_field_cannot_shadow_a_built_in_column(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Index::class)
            ->call('create')
            ->set('form.email', 'raka@example.com')
            ->set('customRows', [['key' => 'name', 'value' => 'shadow']])
            ->call('save')
            ->assertHasErrors(['customRows.0.key']);

        $this->assertSame(0, Contact::count());
    }

    public function test_contacts_can_be_filtered_by_the_date_they_were_added(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'baru@example.com']);
        $lama = Contact::create(['email' => 'lama@example.com']);
        $lama->forceFill(['created_at' => now()->subDays(10)])->save();

        Livewire::test(Index::class)
            ->set('range', '7d')
            ->assertSee('baru@example.com')
            ->assertDontSee('lama@example.com');

        Livewire::test(Index::class)
            ->set('range', '30d')
            ->assertSee('baru@example.com')
            ->assertSee('lama@example.com');
    }

    public function test_the_lists_dialog_opens_and_filters_by_a_list(): void
    {
        $this->actingAs($this->owner());
        $list = ContactList::create(['name' => 'Newsletter']);
        Contact::create(['email' => 'raka@example.com'])->lists()->attach($list->id, ['added_at' => now()]);
        Contact::create(['email' => 'budi@example.com']);

        Livewire::test(Index::class)
            ->call('openLists')
            ->assertSee('Newsletter')
            ->call('showListContacts', $list->id)
            ->assertSet('showLists', false)
            ->assertSet('list', (string) $list->id)
            ->assertSee('raka@example.com')
            ->assertDontSee('budi@example.com');
    }
}
