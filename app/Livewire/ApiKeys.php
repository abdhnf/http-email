<?php

namespace App\Livewire;

use App\Models\ApiKey;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('API keys')]
class ApiKeys extends Component
{
    /** Runs on every request, including Livewire actions. */
    public function boot(): void
    {
        $this->authorize('manage_api_keys');
    }

    public bool $showForm = false;

    public string $name = '';

    public string $permission = 'email_access';

    /** Also read emails sent by other keys, the dashboard and broadcasts. */
    public bool $readsAllEmails = false;

    /** Shown once right after creation. */
    public ?string $newToken = null;

    public function create(): void
    {
        $this->reset('name', 'newToken', 'readsAllEmails');
        $this->permission = 'email_access';
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'permission' => ['required', Rule::in(array_keys($this->grantable()))],
        ]);

        $readsAll = $this->readsAllEmails && $this->permission !== 'sending_access';
        if ($readsAll && ! auth()->user()->can('view_email_content')) {
            $this->addError('readsAllEmails', 'Only somebody who can read email content can create a key that reads all emails.');

            return;
        }

        [, $token] = ApiKey::generate($this->name, $this->permission, $readsAll);
        $this->newToken = $token;
    }

    public function close(): void
    {
        $this->showForm = false;
        $this->newToken = null;
    }

    public function revoke(int $id): void
    {
        ApiKey::findOrFail($id)->update(['revoked_at' => now()]);
        $this->dispatch('toast', message: 'Key revoked');
    }

    /**
     * A key must not reach further than the person who creates it, so full access is only offered to
     * someone who can manage the audience in the dashboard too.
     *
     * @return array<string, string>
     */
    private function grantable(): array
    {
        $user = auth()->user();
        $full = $user->can('manage_contacts') && $user->can('manage_templates') && $user->can('manage_broadcasts');

        return $full ? ApiKey::PERMISSIONS : array_diff_key(ApiKey::PERMISSIONS, ['full_access' => true]);
    }

    public function render()
    {
        return view('livewire.api-keys', [
            'grantable' => $this->grantable(),
            'keys' => ApiKey::withCount('emails')->orderByRaw('revoked_at is not null')->latest()->get(),
        ]);
    }
}
