<?php

namespace App\Livewire\Contacts;

use App\Contacts\ContactFileReader;
use App\Jobs\ImportContactsJob;
use App\Models\ContactImport;
use App\Models\ContactList;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;
use ZipArchive;

#[Title('Import contacts')]
class Import extends Component
{
    use WithFileUploads;

    /** Matches the importer limit in docs/rancangan-broadcast.md 5.1.5. */
    public const MAX_KB = 10240;

    public $file;

    public string $stage = 'upload';

    public ?int $importId = null;

    public array $headers = [];

    public array $preview = [];

    /** @var list<string> */
    public array $sheets = [];

    public string $sheet = '';

    /** @var array{email: ?int, name: ?int, custom: array<string, int>} */
    public array $mapping = ['email' => null, 'name' => null, 'custom' => []];

    public string $listChoice = 'new';

    public ?int $listId = null;

    public string $listName = '';

    public bool $updateExisting = true;

    public function boot(): void
    {
        $this->authorize('manage_contacts');
    }

    public function prepare(): void
    {
        $this->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KB],
        ], [], ['file' => 'file']);

        $extension = strtolower($this->file->getClientOriginalExtension());

        if (! in_array($extension, ['xlsx', 'csv'], true)) {
            throw ValidationException::withMessages([
                'file' => 'Gunakan file .xlsx atau .csv. File .xls lama harus disimpan ulang sebagai .xlsx.',
            ]);
        }

        $this->assertSpreadsheet((string) $this->file->getRealPath(), $extension);

        $original = $this->file->getClientOriginalName();
        $filename = 'imports/'.Str::uuid().'.'.$extension;
        $this->file->storeAs('imports', basename($filename), 'local');
        $this->file = null;

        $import = ContactImport::create([
            'filename' => $filename,
            'original_filename' => $original,
            'format' => $extension,
            'status' => 'pending',
            'created_by' => auth()->id(),
        ]);

        $this->importId = $import->id;

        if (! $this->readFile($import)) {
            return;
        }

        $this->stage = 'mapping';
    }

    public function updatedSheet(): void
    {
        $import = $this->import();
        if ($import && ! $this->readFile($import)) {
            return;
        }
    }

    public function start(): void
    {
        $import = $this->import() ?? throw ValidationException::withMessages(['file' => 'Upload a file first.']);

        $this->validate([
            'mapping.email' => ['required', 'integer', 'min:0'],
        ], [], ['mapping.email' => 'email column']);

        $import->forceFill([
            'mapping' => $this->mapping,
            'sheet' => $this->sheet !== '' ? $this->sheet : null,
            'contact_list_id' => $this->resolveListId(),
            'update_existing' => $this->updateExisting,
            'status' => 'pending',
            'total_rows' => 0,
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'failed_rows' => 0,
            'errors' => null,
        ])->save();

        ImportContactsJob::dispatch($import->id);

        $this->stage = 'running';
    }

    public function refresh(): void
    {
        $import = $this->import();

        if ($import && in_array($import->status, ['completed', 'failed'], true)) {
            $this->stage = 'done';
        }
    }

    public function resetImport(): void
    {
        $import = $this->import();

        if ($import && $import->status === 'pending') {
            Storage::disk('local')->delete($import->filename);
            $import->delete();
        }

        $this->reset('importId', 'headers', 'preview', 'sheets', 'sheet', 'listName', 'listId');
        $this->mapping = ['email' => null, 'name' => null, 'custom' => []];
        $this->listChoice = 'new';
        $this->updateExisting = true;
        $this->stage = 'upload';
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.contacts.import', [
            'import' => $this->import(),
            'lists' => ContactList::orderBy('name')->get(),
            'uploadMax' => $this->iniBytes((string) ini_get('upload_max_filesize')),
            'postMax' => $this->iniBytes((string) ini_get('post_max_size')),
        ]);
    }

    private function import(): ?ContactImport
    {
        return $this->importId ? ContactImport::with('list')->find($this->importId) : null;
    }

    /** Reads headers, a short preview and the auto-mapping; false when the file cannot be parsed. */
    private function readFile(ContactImport $import): bool
    {
        try {
            $reader = ContactFileReader::make(Storage::disk('local')->path($import->filename), $import->format);

            if ($this->sheet !== '') {
                $reader->useSheet($this->sheet);
            }

            $this->headers = $reader->headers();
            $this->sheets = $this->sheetChoices($reader->sheets());
            $this->preview = $this->firstRows($reader);
            $this->mapping = $this->autoMap($this->headers);
        } catch (Throwable $e) {
            report($e);
            $this->addError('file', 'File tidak bisa dibaca sebagai spreadsheet: '.$e->getMessage());

            return false;
        }

        return true;
    }

    /** @param  list<string>  $sheets  @return list<string> */
    private function sheetChoices(array $sheets): array
    {
        $help = ['petunjuk', 'panduan', 'panduan variabel', 'instruksi'];

        return array_values(array_filter(
            $sheets,
            fn (string $name) => ! in_array(strtolower(trim($name)), $help, true)
        ));
    }

    /** @return list<list<string>> */
    private function firstRows(ContactFileReader $reader): array
    {
        $rows = [];

        foreach ($reader->rows() as $row) {
            $rows[] = $row;
            if (count($rows) >= 5) {
                break;
            }
        }

        return $rows;
    }

    /** @param  list<string>  $headers  @return array{email: ?int, name: ?int, custom: array<string, int>} */
    private function autoMap(array $headers): array
    {
        $keys = array_map([ContactFileReader::class, 'headerKey'], $headers);

        $email = $this->firstMatchingIndex($keys, ['email', 'e_mail', 'email_address', 'alamat_email', 'surel']);
        $name = $this->firstMatchingIndex($keys, ['name', 'nama', 'full_name', 'nama_lengkap', 'nama_kontak']);

        $custom = [];
        $seen = [];

        foreach ($keys as $index => $key) {
            if ($index === $email || $index === $name) {
                continue;
            }
            if (in_array($key, ['email', 'name'], true)) {
                continue; // a second "Email" column must not shadow the real one
            }

            $unique = $key;
            $suffix = 2;
            while (isset($seen[$unique])) {
                $unique = $key.'_'.$suffix++;
            }
            $seen[$unique] = true;
            $custom[$unique] = $index;
        }

        return ['email' => $email, 'name' => $name, 'custom' => $custom];
    }

    /**
     * @param  list<string>  $keys
     * @param  list<string>  $candidates
     */
    private function firstMatchingIndex(array $keys, array $candidates): ?int
    {
        foreach ($candidates as $candidate) {
            $index = array_search($candidate, $keys, true);
            if ($index !== false) {
                return $index;
            }
        }

        foreach ($keys as $index => $key) {
            foreach ($candidates as $candidate) {
                if (str_contains($key, $candidate)) {
                    return $index;
                }
            }
        }

        return null;
    }

    private function resolveListId(): ?int
    {
        if ($this->listChoice === 'none') {
            return null;
        }

        if ($this->listChoice === 'existing') {
            if (! $this->listId) {
                throw ValidationException::withMessages(['listId' => 'Pilih list atau buat list baru.']);
            }

            return ContactList::findOrFail($this->listId)->id;
        }

        $name = trim($this->listName) !== '' ? trim($this->listName) : 'Import '.now()->format('d M Y H:i');

        return ContactList::firstOrCreate(['name' => Str::limit($name, 80, '')])->id;
    }

    /** An XLSX must really be a spreadsheet zip; the extension alone proves nothing. */
    private function assertSpreadsheet(string $path, string $extension): void
    {
        if ($extension === 'csv') {
            $head = (string) file_get_contents($path, false, null, 0, 8192);
            if (str_contains($head, "\0")) {
                throw ValidationException::withMessages(['file' => 'File CSV ini berisi data biner, bukan teks.']);
            }

            return;
        }

        $zip = new ZipArchive;
        $opened = $zip->open($path) === true;

        if (! $opened) {
            throw ValidationException::withMessages(['file' => 'File .xlsx tidak valid (bukan arsip spreadsheet).']);
        }

        $hasWorkbook = $zip->locateName('[Content_Types].xml') !== false
            && $zip->locateName('xl/workbook.xml') !== false;
        $zip->close();

        if (! $hasWorkbook) {
            throw ValidationException::withMessages(['file' => 'File .xlsx tidak berisi workbook Excel.']);
        }
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }

        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
