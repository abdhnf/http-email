<div>
    <x-ui.page-header title="Users" description="People who can sign in to this dashboard. What each person can do comes from their role.">
        <x-slot:actions>
            <x-ui.button wire:click="create"><x-ui.icon name="plus" class="size-4" /> Add user</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 sm:w-80">
        <div class="relative">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
            <input wire:model.live.debounce.300ms="search" type="search" class="form-control pl-9" placeholder="Search name or email" aria-label="Search users">
        </div>
    </div>

    <x-ui.card :padding="false" class="relative overflow-x-auto">
        {{-- Phones: one card per user --}}
        <ul class="divide-y divide-line md:hidden">
            @forelse ($users as $u)
                <li wire:key="mu-{{ $u->id }}" class="px-4 py-4">
                    <div class="flex items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-accent-soft text-[13px] font-semibold text-accent">{{ $u->initials() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[14px] font-medium">{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-[12px] font-normal text-muted">(you)</span>@endif</p>
                            <p class="truncate text-[12.5px] text-muted">{{ $u->email }}</p>
                        </div>
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-center gap-2 pl-[52px] text-[12px] text-muted">
                        @if ($u->role)
                            <x-ui.badge :tone="$u->role->is_owner ? 'accent' : 'neutral'">{{ $u->role->name }}</x-ui.badge>
                        @else
                            <x-ui.badge tone="warn">No role</x-ui.badge>
                        @endif
                        <x-ui.badge :tone="$u->is_active ? 'ok' : 'neutral'" dot>{{ $u->is_active ? 'Active' : 'Deactivated' }}</x-ui.badge>
                        <span>{{ $u->last_login_at?->diffForHumans(short: true) ?? 'Never signed in' }}</span>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1 pl-10">
                        <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $u->id }})">Edit</x-ui.button>
                        @unless ($u->is(auth()->user()))
                            <x-ui.button variant="ghost" size="sm" wire:click="toggleActive({{ $u->id }})">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</x-ui.button>
                            <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $u->id }})" wire:confirm="Remove {{ $u->name }}? They will lose access immediately." class="text-bad hover:bg-bad-soft hover:text-bad">Remove</x-ui.button>
                        @endunless
                    </div>
                </li>
            @empty
                <li><x-ui.empty title="No users found" /></li>
            @endforelse
        </ul>

        <table class="table min-w-[720px] max-md:hidden">
            <thead>
                <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Last sign-in</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($users as $u)
                    <tr wire:key="u-{{ $u->id }}" >
                        <td>
                            <div class="flex items-center gap-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-accent-soft text-[13px] font-semibold text-accent">{{ $u->initials() }}</span>
                                <div class="min-w-0">
                                    <p class="truncate font-medium">{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-[12px] font-normal text-muted">(you)</span>@endif</p>
                                    <p class="truncate text-[12.5px] text-muted">{{ $u->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            @if ($u->role)
                                <x-ui.badge :tone="$u->role->is_owner ? 'accent' : 'neutral'">{{ $u->role->name }}</x-ui.badge>
                            @else
                                <x-ui.badge tone="warn">No role</x-ui.badge>
                            @endif
                        </td>
                        <td><x-ui.badge :tone="$u->is_active ? 'ok' : 'neutral'" dot>{{ $u->is_active ? 'Active' : 'Deactivated' }}</x-ui.badge></td>
                        <td class="text-muted">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                        <td>
                            <div class="flex justify-end gap-1">
                                <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $u->id }})">Edit</x-ui.button>
                                @unless ($u->is(auth()->user()))
                                    <x-ui.button variant="ghost" size="sm" wire:click="toggleActive({{ $u->id }})">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</x-ui.button>
                                    <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $u->id }})" wire:confirm="Remove {{ $u->name }}? They will lose access immediately." class="text-bad hover:bg-bad-soft hover:text-bad">Remove</x-ui.button>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-ui.empty title="No users found" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </x-ui.card>

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit user' : 'Add user'" close="$set('showForm', false)">
            <form id="user-form" wire:submit="save" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="u-name" class="form-label">Name</label>
                        <input id="u-name" wire:model="form.name" class="form-control" autocomplete="off">
                        @error('form.name') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="u-email" class="form-label">Email</label>
                        <input id="u-email" wire:model="form.email" type="email" class="form-control" autocomplete="off">
                        @error('form.email') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <span class="form-label">Role</span>
                    <div class="space-y-2">
                        @foreach ($roles as $r)
                            <label wire:key="ro-{{ $r->id }}" @class(['flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm transition-colors', 'border-accent bg-accent-soft' => (int) $form['role_id'] === $r->id, 'border-line hover:bg-surface-2' => (int) $form['role_id'] !== $r->id])>
                                <input type="radio" wire:model.live="form.role_id" value="{{ $r->id }}" class="mt-0.5 form-check-input">
                                <span class="min-w-0">
                                    <span class="font-medium">{{ $r->name }}</span>
                                    <span class="ml-1 text-[12px] text-muted">{{ $r->is_owner ? 'all permissions' : count($r->effectivePermissions()).' permissions' }}</span>
                                    @if ($r->description)<br><span class="text-[12.5px] text-muted">{{ $r->description }}</span>@endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('form.role_id') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="u-password" class="form-label">{{ $editingId ? 'New password' : 'Password' }}</label>
                    <input id="u-password" wire:model="form.password" type="password" class="form-control" autocomplete="new-password" placeholder="{{ $editingId ? 'Leave blank to keep current' : 'At least 10 characters' }}">
                    @error('form.password') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="form.is_active" class="form-check-input"> Active (can sign in)
                </label>
                @error('form.is_active') <p class="text-[13px] text-bad">{{ $message }}</p> @enderror
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="user-form">{{ $editingId ? 'Save changes' : 'Add user' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
