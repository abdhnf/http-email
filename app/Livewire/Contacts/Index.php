<?php

namespace App\Livewire\Contacts;

use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Contacts')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $list = '';

    #[Url(except: '')]
    public string $range = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    /** @var list<array{key: string, value: string}> */
    public array $customRows = [];

    public bool $showLists = false;

    public string $listName = '';

    /** @var list<int> contact ids ticked in the table */
    public array $selected = [];

    public ?int $bulkListId = null;

    public function boot(): void
    {
        $this->authorize('view_contacts');
    }

    public function mount(): void
    {
        $this->resetForm();
    }

    public function updating(string $name): void
    {
        if (in_array($name, ['search', 'status', 'list', 'range'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'list', 'range');
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('manage_contacts');
        $this->resetForm();
        $this->customRows = [['key' => '', 'value' => '']];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('manage_contacts');
        $contact = Contact::findOrFail($id);

        $this->editingId = $contact->id;
        $this->form = [
            'email' => $contact->email,
            'name' => (string) $contact->name,
            'list_id' => $contact->lists()->value('contact_lists.id'),
        ];

        $this->customRows = collect($contact->custom ?? [])
            ->map(fn ($value, $key) => ['key' => (string) $key, 'value' => (string) $value])
            ->values()
            ->all() ?: [['key' => '', 'value' => '']];

        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function addCustomRow(): void
    {
        $this->customRows[] = ['key' => '', 'value' => ''];
    }

    public function removeCustomRow(int $index): void
    {
        unset($this->customRows[$index]);
        $this->customRows = array_values($this->customRows);
    }

    public function save(): void
    {
        $this->authorize('manage_contacts');

        // Normalise first so "Raka@Example.com" cannot slip past the unique rule.
        $this->form['email'] = Contact::normalizeEmail((string) $this->form['email']);

        $this->validate([
            'form.email' => ['required', 'email', 'max:320', Rule::unique('contacts', 'email')->ignore($this->editingId)],
            'form.name' => ['nullable', 'string', 'max:255'],
            'form.list_id' => ['nullable', 'integer', 'exists:contact_lists,id'],
        ], [], ['form.email' => 'email', 'form.name' => 'name', 'form.list_id' => 'list']);

        $custom = $this->collectCustomFields();

        if ($custom === null) {
            return; // collectCustomFields() already added the error
        }

        $data = ['email' => $this->form['email'], 'name' => trim((string) $this->form['name']) ?: null];
        $contact = $this->editingId ? Contact::findOrFail($this->editingId) : new Contact;
        $contact->fill($data + ['source' => $contact->exists ? $contact->source : 'manual']);
        $contact->custom = $custom === [] ? null : $custom;
        $contact->save();

        if ($this->form['list_id']) {
            $contact->lists()->syncWithoutDetaching([(int) $this->form['list_id'] => ['added_at' => now()]]);
        }

        $this->showForm = false;
        $this->dispatch('toast', message: $this->editingId ? 'Contact updated' : 'Contact added');
        $this->resetForm();
    }

    public function delete(int $id): void
    {
        $this->authorize('manage_contacts');
        Contact::findOrFail($id)->delete();
        $this->dispatch('toast', message: 'Contact removed');
    }

    public function toggleStatus(int $id): void
    {
        $this->authorize('manage_contacts');
        $contact = Contact::findOrFail($id);

        if ($contact->isSubscribed()) {
            $contact->unsubscribe();
            $this->dispatch('toast', message: "{$contact->email} unsubscribed");
        } else {
            $contact->resubscribe();
            $this->dispatch('toast', message: "{$contact->email} subscribed again");
        }
    }

    /** The lists dialog: create, inspect and remove audiences from one place. */
    public function openLists(): void
    {
        $this->authorize('view_contacts');
        $this->resetErrorBag();
        $this->listName = '';
        $this->showLists = true;
    }

    public function createList(): void
    {
        $this->authorize('manage_contacts');

        $this->validate(['listName' => ['required', 'string', 'max:80', 'unique:contact_lists,name']], [], ['listName' => 'list name']);

        ContactList::create(['name' => trim($this->listName)]);
        $this->listName = '';
        $this->dispatch('toast', message: 'List created');
    }

    public function showListContacts(int $id): void
    {
        $this->list = (string) $id;
        $this->showLists = false;
        $this->resetPage();
    }

    /** @param  list<int|string>  $ids  ids of the rows currently on screen */
    public function togglePageSelection(array $ids): void
    {
        $this->authorize('manage_contacts');

        $ids = array_values(array_unique(array_map('intval', $ids)));
        $missing = array_diff($ids, $this->selected);

        $this->selected = $missing === []
            ? array_values(array_diff($this->selected, $ids))
            : array_values(array_unique(array_merge($this->selected, $ids)));
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->bulkListId = null;
    }

    public function bulkAddToList(): void
    {
        $this->authorize('manage_contacts');
        $this->validate(['bulkListId' => ['required', 'integer', 'exists:contact_lists,id']], [], ['bulkListId' => 'list']);

        if ($this->selected === []) {
            return;
        }

        $pivot = collect($this->selected)
            ->mapWithKeys(fn ($id) => [(int) $id => ['added_at' => now()]])
            ->all();

        ContactList::findOrFail($this->bulkListId)->contacts()->syncWithoutDetaching($pivot);

        $count = count($this->selected);
        $this->dispatch('toast', message: "{$count} kontak ditambahkan ke list");
        $this->clearSelection();
    }

    public function bulkUnsubscribe(): void
    {
        $this->authorize('manage_contacts');

        $count = 0;
        Contact::whereIn('id', $this->selected)
            ->where('status', '!=', 'unsubscribed')
            ->get()
            ->each(function (Contact $contact) use (&$count) {
                $contact->unsubscribe();
                $count++;
            });

        $this->dispatch('toast', message: "{$count} kontak di-unsubscribe");
        $this->clearSelection();
    }

    public function bulkDelete(): void
    {
        $this->authorize('manage_contacts');

        $count = Contact::whereIn('id', $this->selected)->delete();
        $this->dispatch('toast', message: "{$count} kontak dihapus");
        $this->clearSelection();
    }

    public function deleteList(int $id): void
    {
        $this->authorize('manage_contacts');
        ContactList::findOrFail($id)->delete();

        if ($this->list === (string) $id) {
            $this->list = '';
        }

        $this->dispatch('toast', message: 'List deleted. The contacts themselves are kept.');
    }

    public function render()
    {
        $contacts = $this->filtered()
            ->with('lists:id,name')
            ->orderByDesc('id')
            ->paginate(25);

        $pageIds = $contacts->pluck('id')->map(fn ($id) => (int) $id)->all();

        return view('livewire.contacts.index', [
            'contacts' => $contacts,
            'pageIds' => $pageIds,
            'allSelected' => $pageIds !== [] && array_diff($pageIds, $this->selected) === [],
            'lists' => ContactList::withCount('contacts')->orderBy('name')->get(),
            'counts' => Contact::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'total' => Contact::count(),
            'customKeys' => $this->customKeys(),
            'exportUrl' => route('contacts.export', array_filter([
                'search' => $this->search, 'status' => $this->status, 'list' => $this->list, 'range' => $this->range,
            ])),
        ]);
    }

    private function filtered(): Builder
    {
        return Contact::query()
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->list !== '', fn (Builder $q) => $q->whereHas('lists', fn (Builder $q) => $q->where('contact_lists.id', (int) $this->list)))
            ->when($this->range !== '', fn (Builder $q) => $q->where('created_at', '>=', match ($this->range) {
                '1h' => now()->subHour(),
                '24h' => now()->subDay(),
                '7d' => now()->subDays(7),
                default => now()->subDays(30),
            }))
            ->when(trim($this->search) !== '', function (Builder $q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn (Builder $q) => $q->where('email', 'ilike', $term)
                    ->orWhere('name', 'ilike', $term)
                    ->orWhereRaw('custom::text ilike ?', [$term]));
            });
    }

    /**
     * Turns the repeater rows into the jsonb map. Returns null (after adding an
     * error) when a row is unusable, so nothing half-saved lands in the database.
     *
     * @return array<string, string>|null
     */
    private function collectCustomFields(): ?array
    {
        $custom = [];

        foreach (array_values($this->customRows) as $index => $row) {
            $rawKey = (string) ($row['key'] ?? '');
            $value = trim((string) ($row['value'] ?? ''));
            $key = Contact::customKey($rawKey);

            if ($rawKey === '' && $value === '') {
                continue;
            }

            if ($key === '') {
                $this->addError("customRows.{$index}.key", 'Isi nama kolomnya, misalnya "kota".');

                return null;
            }

            if (in_array($key, ['email', 'name'], true)) {
                $this->addError("customRows.{$index}.key", "\"{$key}\" sudah dipakai kolom bawaan.");

                return null;
            }

            $custom[$key] = mb_substr($value, 0, 1000);
        }

        return $custom;
    }

    /** @return list<string> custom field names already in use, offered as datalist suggestions */
    private function customKeys(): array
    {
        return cache()->remember('contacts.custom.keys', 60, function () {
            try {
                $rows = DB::select(
                    "select distinct k from contacts, lateral jsonb_object_keys(coalesce(custom, '{}'::jsonb)) as k order by k limit 40"
                );
            } catch (\Throwable) {
                return [];
            }

            return array_map(fn ($row) => (string) $row->k, $rows);
        });
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->form = ['email' => '', 'name' => '', 'list_id' => null];
        $this->customRows = [['key' => '', 'value' => '']];
        $this->resetErrorBag();
    }
}
