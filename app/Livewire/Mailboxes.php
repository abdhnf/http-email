<?php

namespace App\Livewire;

use App\Models\Email;
use App\Models\Mailbox;
use App\Models\User;
use App\Support\Address;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Mailboxes')]
class Mailboxes extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $address = '';

    public string $display_name = '';

    public string $telegram_chat_id = '';

    public bool $is_active = true;

    /** Access per user id: none | read | reply. @var array<int, string> */
    public array $access = [];

    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_mailboxes');
    }

    public function create(): void
    {
        $this->reset('editingId', 'address', 'display_name', 'telegram_chat_id', 'is_active', 'access');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $mailbox = Mailbox::with('members')->findOrFail($id);
        $this->editingId = $mailbox->id;
        $this->address = $mailbox->address;
        $this->display_name = (string) $mailbox->display_name;
        $this->telegram_chat_id = (string) $mailbox->telegram_chat_id;
        $this->is_active = $mailbox->is_active;
        $this->access = $mailbox->members->mapWithKeys(fn (User $u) => [$u->id => $u->pivot->can_reply ? 'reply' : 'read'])->all();
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        $mailbox = $this->editingId ? Mailbox::findOrFail($this->editingId) : new Mailbox;
        // The address is fixed once mail has been received for it.
        $this->address = $mailbox->exists ? $mailbox->address : strtolower(trim($this->address));

        $this->validate([
            'address' => ['required', 'string', 'max:150', Rule::unique('mailboxes', 'address')->ignore($this->editingId), function ($attribute, $value, $fail) {
                if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $fail('Enter a full address, such as info@example.com.');
                } elseif (Address::mailbox($value) !== $value) {
                    $fail('Leave out the +tag. Mail to info+anything@… arrives in info@… by itself.');
                }
            }],
            'display_name' => ['nullable', 'string', 'max:80', 'regex:/\A[^\r\n<>]*\z/'],
            'telegram_chat_id' => ['nullable', 'string', 'max:64', 'regex:/\A(-?\d+|@\w+)\z/'],
            'is_active' => ['boolean'],
            'access.*' => [Rule::in(['none', 'read', 'reply'])],
        ], [
            'address.unique' => 'This mailbox already exists.',
            'telegram_chat_id.regex' => 'A chat ID is a number (groups start with -) or @channelname.',
            'display_name.regex' => 'The name cannot contain < or >.',
        ], ['telegram_chat_id' => 'chat ID', 'display_name' => 'display name']);

        $members = collect($this->access)->filter(fn ($level) => $level !== 'none');
        $known = User::whereIn('id', $members->keys())->pluck('id');

        DB::transaction(function () use ($mailbox, $members, $known) {
            $mailbox->fill([
                'address' => $this->address,
                'display_name' => trim($this->display_name) ?: null,
                'telegram_chat_id' => trim($this->telegram_chat_id) ?: null,
                'is_active' => $this->is_active,
            ])->save();
            $mailbox->members()->sync($members->only($known)->map(fn ($level) => ['can_reply' => $level === 'reply'])->all());
        });

        $this->showForm = false;
        $this->dispatch('toast', message: $this->editingId ? 'Mailbox updated' : 'Mailbox added');
    }

    public function delete(int $id): void
    {
        $mailbox = Mailbox::findOrFail($id);
        if ($mailbox->inboundEmails()->exists() || Email::where('mailbox_id', $mailbox->id)->exists()) {
            $this->dispatch('toast', type: 'error', message: 'This mailbox still holds mail. Deactivate it instead.');

            return;
        }

        $mailbox->threads()->delete();
        $mailbox->delete();
        $this->dispatch('toast', message: 'Mailbox removed');
    }

    public function render()
    {
        return view('livewire.mailboxes', [
            'domains' => Mailbox::with('members')->withCount('inboundEmails')->orderBy('address')->get()
                ->groupBy(fn (Mailbox $m) => $m->domain())->sortKeys(),
            'users' => $this->showForm ? User::with('role')->where('is_active', true)->orderBy('name')->get() : collect(),
            'receiving' => trim((string) config('mailroute.inbound_secret')) !== '',
        ]);
    }
}
