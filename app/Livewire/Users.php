<?php

namespace App\Livewire;

use App\MiniApp\AccountLinks;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Users')]
class Users extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public array $form = [];

    public function mount(): void
    {
        $this->authorize('manage_users');
        $this->resetForm();
    }

    public function create(): void
    {
        $this->authorize('manage_users');
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('manage_users');
        $user = $this->manageable($id);
        $this->editingId = $user->id;
        $this->form = [
            'name' => $user->name,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'is_active' => $user->is_active,
            'password' => '',
        ];
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorize('manage_users');
        $user = $this->editingId ? $this->manageable($this->editingId) : null;

        $this->validate([
            'form.name' => ['required', 'string', 'max:100'],
            'form.email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'form.role_id' => ['required', 'exists:roles,id'],
            'form.password' => [$user ? 'nullable' : 'required', Password::min(10)],
        ], [], ['form.role_id' => 'role', 'form.password' => 'password']);

        $role = Role::find($this->form['role_id']);
        $active = (bool) $this->form['is_active'];

        if (! auth()->user()->canGrantRole($role)) {
            $this->addError('form.role_id', 'This role can do more than yours. Ask an owner to assign it.');

            return;
        }

        // Never leave the system without an active owner.
        if ($user && $user->isOwner() && (! $role->is_owner || ! $active) && User::otherActiveOwners($user->id) === 0) {
            $this->addError('form.role_id', 'This is the last active owner. Make someone else an owner first.');

            return;
        }
        if ($user && $user->is(auth()->user()) && ! $active) {
            $this->addError('form.is_active', 'You cannot deactivate your own account.');

            return;
        }

        $data = [
            'name' => $this->form['name'],
            'email' => $this->form['email'],
            'role_id' => $role->id,
            'is_active' => $active,
        ];
        if (($this->form['password'] ?? '') !== '') {
            $data['password'] = $this->form['password'];
        }

        // Another address may be another person, whose Google account is not the one connected before.
        if ($user && strcasecmp($user->email, $data['email']) !== 0) {
            $user->withoutGoogle();
            app(AccountLinks::class)->disconnect($user);
        }
        // Somebody else sets a password when the account is lost or taken over, so nothing connected before may stay.
        if ($user && isset($data['password']) && ! $user->is(auth()->user())) {
            app(AccountLinks::class)->disconnect($user);
        }

        $user ? $user->update($data) : User::create($data);
        if ($user?->is(auth()->user())) {
            auth()->guard()->keepThisDevice();
        }

        $this->form['password'] = '';
        $this->showForm = false;
        $this->dispatch('toast', message: $user ? 'User updated' : 'User added');
    }

    public function toggleActive(int $id): void
    {
        $this->authorize('manage_users');
        $user = $this->manageable($id);

        if ($user->is(auth()->user())) {
            $this->dispatch('toast', type: 'error', message: 'You cannot deactivate your own account.');

            return;
        }
        if ($user->is_active && $user->isOwner() && User::otherActiveOwners($user->id) === 0) {
            $this->dispatch('toast', type: 'error', message: 'This is the last active owner.');

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);
        $this->dispatch('toast', message: $user->is_active ? 'User activated' : 'User deactivated');
    }

    public function delete(int $id): void
    {
        $this->authorize('manage_users');
        $user = $this->manageable($id);

        if ($user->is(auth()->user())) {
            $this->dispatch('toast', type: 'error', message: 'You cannot delete your own account.');

            return;
        }
        if ($user->isOwner() && User::otherActiveOwners($user->id) === 0) {
            $this->dispatch('toast', type: 'error', message: 'This is the last active owner.');

            return;
        }

        $user->delete();
        $this->dispatch('toast', message: 'User removed');
    }

    /** Checked on every action; the page only hides the buttons. */
    private function manageable(int $id): User
    {
        $user = User::with('role')->findOrFail($id);
        abort_unless(auth()->user()->canManageUser($user), 403);

        return $user;
    }

    /** @return Collection<int, Role> */
    private function grantableRoles(): Collection
    {
        return Role::orderByDesc('is_owner')->orderBy('name')->get()
            ->filter(fn (Role $role) => auth()->user()->canGrantRole($role))->values();
    }

    private function resetForm(): void
    {
        $roles = $this->grantableRoles();
        $this->editingId = null;
        $this->form = [
            'name' => '',
            'email' => '',
            'role_id' => ($roles->where('is_owner', false)->sortBy('id')->first() ?? $roles->first())?->id,
            'is_active' => true,
            'password' => '',
        ];
        $this->resetErrorBag();
    }

    public function render()
    {
        $users = User::with('role')
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'ilike', '%'.trim($this->search).'%')
                ->orWhere('email', 'ilike', '%'.trim($this->search).'%')))
            ->orderByDesc('is_active')->orderBy('name')
            ->get();

        return view('livewire.users', [
            'users' => $users,
            'roles' => $this->showForm ? $this->grantableRoles() : [],
        ]);
    }
}
