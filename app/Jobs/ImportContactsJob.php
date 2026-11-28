<?php

namespace App\Jobs;

use App\Broadcasts\ContactFields;
use App\Contacts\ContactFileReader;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Support\Address;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Streams an uploaded CSV/XLSX and upserts contacts in chunks, so a 50k-row
 * file never has to fit in memory.
 */
class ImportContactsJob implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 500;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $importId)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $import = ContactImport::find($this->importId);

        if (! $import || ! $import->isRunning()) {
            return;
        }

        $import->forceFill(['status' => 'running'])->save();

        try {
            $this->process($import);
            $import->forceFill(['status' => 'completed'])->save();
        } catch (Throwable $e) {
            report($e);
            $import->forceFill([
                'status' => 'failed',
                'errors' => array_slice(array_merge($import->errors ?? [], [
                    ['row' => 0, 'value' => '', 'reason' => $e->getMessage()],
                ]), 0, 100),
            ])->save();
        } finally {
            // New custom columns may have arrived; the editors read this list.
            ContactFields::forget();
            Storage::disk('local')->delete($import->filename);
        }
    }

    private function process(ContactImport $import): void
    {
        $path = Storage::disk('local')->path($import->filename);
        $reader = ContactFileReader::make($path, $import->format);

        if ($import->sheet) {
            $reader->useSheet($import->sheet);
        }

        $mapping = $import->mapping ?? [];
        $emailColumn = $mapping['email'] ?? null;

        if ($emailColumn === null) {
            throw new \RuntimeException('No email column was mapped for this import.');
        }

        $nameColumn = $mapping['name'] ?? null;
        $customColumns = $mapping['custom'] ?? [];
        $line = $reader->headerIndex() + 1; // 1-based, for the error report

        $batch = [];

        foreach ($reader->rows() as $row) {
            $line++;
            $email = Contact::normalizeEmail((string) ($row[$emailColumn] ?? ''));

            if ($email === '' || ! Address::isValid($email)) {
                $this->recordFailure($import, $line, (string) ($row[$emailColumn] ?? ''), $email === ''
                    ? 'No email address in this row'
                    : 'Not a valid email address');

                continue;
            }

            // Rows copied straight from the shipped template: never import the fake addresses.
            if (str_ends_with($email, '@contoh.test')) {
                $import->increment('skipped');
                $import->increment('total_rows');

                continue;
            }

            $custom = [];
            foreach ($customColumns as $key => $column) {
                $value = trim((string) ($row[$column] ?? ''));
                if ($value !== '') {
                    $custom[$key] = Str::limit($value, 1000, '');
                }
            }

            $name = $nameColumn !== null ? trim((string) ($row[$nameColumn] ?? '')) : '';

            // Same address twice in one file: the last row wins, the first is not double counted.
            $batch[$email] = [
                'name' => $name !== '' ? Str::limit($name, 255, '') : null,
                'custom' => $custom,
            ];

            $import->increment('total_rows');

            if (count($batch) >= self::CHUNK) {
                $this->flush($import, $batch);
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->flush($import, $batch);
        }
    }

    /**
     * @param  array<string, array{name: ?string, custom: array<string, string>}>  $batch
     */
    private function flush(ContactImport $import, array $batch): void
    {
        $emails = array_keys($batch);
        $existing = Contact::whereIn('email', $emails)->pluck('id', 'email');
        $now = now();

        $rows = [];
        foreach ($batch as $email => $data) {
            $rows[] = [
                'email' => $email,
                'name' => $data['name'],
                'custom' => $data['custom'] === [] ? null : json_encode($data['custom'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'token' => Str::random(40),
                'source' => 'import',
                'status' => 'subscribed',
                'subscribed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($import->update_existing) {
            // Conflicting rows keep their token and unsubscribe status; only the editable fields change.
            Contact::upsert($rows, ['email'], ['name', 'custom', 'updated_at']);
        } else {
            Contact::insertOrIgnore($rows);
        }

        $ids = Contact::whereIn('email', $emails)->pluck('id', 'email');

        if ($import->contact_list_id !== null) {
            $pivot = [];
            foreach ($ids as $id) {
                $pivot[] = [
                    'contact_list_id' => $import->contact_list_id,
                    'contact_id' => $id,
                    'added_at' => $now,
                ];
            }
            if ($pivot !== []) {
                DB::table('contact_list_contact')->insertOrIgnore($pivot);
            }
        }

        $created = count($emails) - $existing->count();
        $import->increment('created', $created);

        if ($import->update_existing) {
            $import->increment('updated', $existing->count());
        } else {
            $import->increment('skipped', $existing->count());
        }
    }

    private function recordFailure(ContactImport $import, int $line, string $value, string $reason): void
    {
        $import->increment('failed_rows');
        $import->increment('total_rows');

        $errors = $import->errors ?? [];
        if (count($errors) < 100) {
            $errors[] = ['row' => $line, 'value' => Str::limit($value, 120, ''), 'reason' => $reason];
            $import->forceFill(['errors' => $errors])->save();
        }
    }
}
