<?php

namespace App\Livewire\Contacts;

use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Database\Eloquent\Builder;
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

    public bool $showForm = false;

    public ?int $editingId = null;

    public array $form = [];

    public bool $showListForm = false;

    public string $listName = '';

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
        if (in_array($name, ['search', 'status', 'list'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'list');
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('manage_contacts');
        $this->resetForm();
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
        $this->resetErrorBag();
        $this->showForm = true;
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

        $data = ['email' => $this->form['email'], 'name' => trim((string) $this->form['name']) ?: null];
        $contact = $this->editingId ? Contact::findOrFail($this->editingId) : new Contact;
        $contact->fill($data + ['source' => $contact->exists ? $contact->source : 'manual'])->save();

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

    public function createList(): void
    {
        $this->authorize('manage_contacts');

        $this->validate(['listName' => ['required', 'string', 'max:80', 'unique:contact_lists,name']], [], ['listName' => 'list name']);

        ContactList::create(['name' => trim($this->listName)]);
        $this->listName = '';
        $this->showListForm = false;
        $this->dispatch('toast', message: 'List created');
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

        return view('livewire.contacts.index', [
            'contacts' => $contacts,
            'lists' => ContactList::withCount('contacts')->orderBy('name')->get(),
            'counts' => Contact::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'total' => Contact::count(),
            'exportUrl' => route('contacts.export', array_filter([
                'search' => $this->search, 'status' => $this->status, 'list' => $this->list,
            ])),
        ]);
    }

    private function filtered(): Builder
    {
        return Contact::query()
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->list !== '', fn (Builder $q) => $q->whereHas('lists', fn (Builder $q) => $q->where('contact_lists.id', (int) $this->list)))
            ->when(trim($this->search) !== '', function (Builder $q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn (Builder $q) => $q->where('email', 'ilike', $term)
                    ->orWhere('name', 'ilike', $term)
                    ->orWhereRaw('custom::text ilike ?', [$term]));
            });
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->form = ['email' => '', 'name' => '', 'list_id' => null];
        $this->resetErrorBag();
    }
}
