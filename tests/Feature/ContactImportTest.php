<?php

namespace Tests\Feature;

use App\Livewire\Contacts\Import;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\ContactList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ContactImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function xlsx(array $rows, string $name = 'kontak.xlsx'): UploadedFile
    {
        $path = sys_get_temp_dir().'/mailroute-fixture-'.bin2hex(random_bytes(6)).'.xlsx';
        $writer = new Writer(new Options);
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        $file = UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
        @unlink($path);

        return $file;
    }

    private function csv(string $content, string $name = 'kontak.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_csv_import_creates_valid_rows_and_reports_the_rest(): void
    {
        $this->actingAs($this->owner());

        $file = $this->csv(
            "email *,name,company\n"
            ."budi@example.test,Budi,Studio Reka\n"
            ."raka@contoh.test,Raka,Lumen\n"   // template example row: skipped
            ."not-an-email,Broken,Corp\n"
        );

        Livewire::test(Import::class)
            ->set('file', $file)
            ->call('prepare')
            ->assertSet('stage', 'mapping')
            ->assertSet('mapping.email', 0)
            ->set('listChoice', 'new')
            ->set('listName', 'Newsletter')
            ->call('start')
            ->assertSet('stage', 'running')
            ->call('refresh')
            ->assertSet('stage', 'done')
            ->assertHasNoErrors();

        $import = ContactImport::firstOrFail();

        $this->assertSame('completed', $import->status);
        $this->assertSame(1, $import->created);
        $this->assertSame(1, $import->skipped);
        $this->assertSame(1, $import->failed_rows);
        $this->assertSame(3, $import->total_rows);

        $this->assertSame(['budi@example.test'], Contact::pluck('email')->all());
        $this->assertSame('Budi', Contact::firstOrFail()->name);
        $this->assertSame('Studio Reka', Contact::firstOrFail()->custom['company']);

        $this->assertSame('Newsletter', ContactList::firstOrFail()->name);
        $this->assertTrue(Contact::firstOrFail()->lists()->where('name', 'Newsletter')->exists());

        $this->assertSame('not-an-email', $import->errors[0]['value']);
    }

    public function test_xlsx_import_works_the_same_way(): void
    {
        $this->actingAs($this->owner());

        $file = $this->xlsx([
            ['email', 'name', 'kota'],
            ['sinta@example.test', 'Sinta', 'Bandung'],
            ['dewi@example.test', 'Dewi', 'Medan'],
        ]);

        Livewire::test(Import::class)
            ->set('file', $file)
            ->call('prepare')
            ->assertSet('stage', 'mapping')
            ->set('listChoice', 'none')
            ->call('start')
            ->call('refresh')
            ->assertSet('stage', 'done');

        $this->assertSame(2, Contact::count());
        $this->assertSame('Bandung', Contact::where('email', 'sinta@example.test')->firstOrFail()->custom['kota']);
        $this->assertSame(2, ContactImport::firstOrFail()->created);
    }

    public function test_legacy_xls_is_rejected_with_a_clear_message(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Import::class)
            ->set('file', UploadedFile::fake()->createWithContent('kontak.xls', 'old binary'))
            ->call('prepare')
            ->assertHasErrors(['file']);
    }

    public function test_a_fake_xlsx_is_rejected(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Import::class)
            ->set('file', UploadedFile::fake()->createWithContent('kontak.xlsx', 'not a zip at all'))
            ->call('prepare')
            ->assertHasErrors(['file']);

        $this->assertSame(0, ContactImport::count());
    }

    public function test_existing_contacts_are_skipped_when_update_is_off(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'budi@example.test', 'name' => 'Budi Lama']);

        $file = $this->csv("email,name\nbudi@example.test,Budi Baru\n");

        Livewire::test(Import::class)
            ->set('file', $file)
            ->call('prepare')
            ->set('listChoice', 'none')
            ->set('updateExisting', false)
            ->call('start')
            ->call('refresh');

        $import = ContactImport::firstOrFail();
        $this->assertSame(0, $import->created);
        $this->assertSame(1, $import->skipped);
        $this->assertSame('Budi Lama', Contact::firstOrFail()->name);
    }

    public function test_existing_contacts_are_updated_by_default(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'budi@example.test', 'name' => 'Budi Lama']);

        $file = $this->csv("email,name\nbudi@example.test,Budi Baru\n");

        Livewire::test(Import::class)
            ->set('file', $file)
            ->call('prepare')
            ->set('listChoice', 'none')
            ->call('start')
            ->call('refresh');

        $this->assertSame('Budi Baru', Contact::firstOrFail()->name);
        $this->assertSame(1, ContactImport::firstOrFail()->updated);
    }

    public function test_import_never_resubscribes_an_unsubscribed_contact(): void
    {
        $this->actingAs($this->owner());
        $contact = Contact::create(['email' => 'budi@example.test']);
        $contact->unsubscribe();

        $file = $this->csv("email,name\nbudi@example.test,Budi\n");

        Livewire::test(Import::class)
            ->set('file', $file)
            ->call('prepare')
            ->set('listChoice', 'none')
            ->call('start')
            ->call('refresh');

        $this->assertSame('unsubscribed', $contact->fresh()->status);
    }

    public function test_developer_without_manage_contacts_cannot_import(): void
    {
        $this->actingAs($this->userWithRole('Developer'));

        Livewire::test(Import::class)->assertForbidden();
    }
}
