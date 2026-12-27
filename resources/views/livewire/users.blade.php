<div>
    <x-ui.page-header title="Users" description="People who can sign in to this dashboard. What each person can do comes from their role.">
        <x-slot:actions>
            <x-ui.button wire:click="create"><x-ui.icon name="plus" /> Add user</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 sm:w-80">
        <div class="relative">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <input wire:model.live.debounce.300ms="search" type="search" class="ui-field pl-9" placeholder="Search name or email" aria-label="Search users">
        </div>
    </div>

    <x-ui.card :padding="false" class="relative overflow-x-auto">
        {{-- Phones: one card per user --}}
        <ul class="divide-y divide-border md:hidden">
            @forelse ($users as $u)
                <li wire:key="mu-{{ $u->id }}" class="px-4 py-4">
                    <div class="flex items-center gap-3">
                        <span class="ui-avatar size-9" aria-hidden="true">{{ $u->initials() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm">{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-xs text-muted-foreground">(you)</span>@endif</p>
                            <p class="truncate text-sm text-muted-foreground">{{ $u->email }}</p>
                        </div>
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-center gap-2 pl-[52px] text-xs text-muted-foreground">
                        @if ($u->role)
                            <x-ui.badge :tone="$u->role->is_owner ? 'info' : 'neutral'">{{ $u->role->name }}</x-ui.badge>
                        @else
                            <x-ui.badge tone="warn">No role</x-ui.badge>
                        @endif
                        <x-ui.badge :tone="$u->is_active ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $u->is_active ? 'Active' : 'Deactivated' }}</x-ui.badge>
                        <span>{{ $u->last_login_at?->diffForHumans(short: true) ?? 'Never signed in' }}</span>
                    </div>
                    @if (auth()->user()->canManageUser($u))
                        <div class="mt-2 flex flex-wrap gap-1 pl-10">
                            <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $u->id }})">Edit</x-ui.button>
                            @unless ($u->is(auth()->user()))
                                <x-ui.button variant="ghost" size="sm" wire:click="toggleActive({{ $u->id }})">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</x-ui.button>
                                <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $u->id }})" wire:confirm="Remove {{ $u->name }}? They will lose access immediately." class="text-bad">Remove</x-ui.button>
                            @endunless
                        </div>
                    @endif
                </li>
            @empty
                <li><x-ui.empty title="No users found" /></li>
            @endforelse
        </ul>

        <table class="ui-table min-w-[720px] max-md:hidden">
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
                                <span class="ui-avatar size-9" aria-hidden="true">{{ $u->initials() }}</span>
                                <div class="min-w-0">
                                    <p class="truncate">{{ $u->name }} @if ($u->is(auth()->user()))<span class="text-xs text-muted-foreground">(you)</span>@endif</p>
                                    <p class="truncate text-sm text-muted-foreground">{{ $u->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            @if ($u->role)
                                <x-ui.badge :tone="$u->role->is_owner ? 'info' : 'neutral'">{{ $u->role->name }}</x-ui.badge>
                            @else
                                <x-ui.badge tone="warn">No role</x-ui.badge>
                            @endif
                        </td>
                        <td><x-ui.badge :tone="$u->is_active ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $u->is_active ? 'Active' : 'Deactivated' }}</x-ui.badge></td>
                        <td class="text-muted-foreground">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                        <td>
                            @if (auth()->user()->canManageUser($u))
                                <div class="flex justify-end gap-1">
                                    <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $u->id }})">Edit</x-ui.button>
                                    @unless ($u->is(auth()->user()))
                                        <x-ui.button variant="ghost" size="sm" wire:click="toggleActive({{ $u->id }})">{{ $u->is_active ? 'Deactivate' : 'Activate' }}</x-ui.button>
                                        <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $u->id }})" wire:confirm="Remove {{ $u->name }}? They will lose access immediately." class="text-bad">Remove</x-ui.button>
                                    @endunless
                                </div>
                            @endif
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
                        <label for="u-name" class="ui-label">Name</label>
                        <input id="u-name" wire:model="form.name" @invalid('form.name') class="ui-field" autocomplete="off">
                        <x-ui.error for="form.name" />
                    </div>
                    <div>
                        <label for="u-email" class="ui-label">Email</label>
                        <input id="u-email" wire:model="form.email" @invalid('form.email') type="email" class="ui-field" autocomplete="off">
                        <x-ui.error for="form.email" />
                    </div>
                </div>

                <div>
                    <span class="ui-label">Role</span>
                    <div class="space-y-2">
                        @foreach ($roles as $r)
                            <label wire:key="ro-{{ $r->id }}" @class(['flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm transition-colors', 'border-foreground bg-accent' => (int) $form['role_id'] === $r->id, 'border-border hover:bg-accent' => (int) $form['role_id'] !== $r->id])>
                                <input type="radio" wire:model.live="form.role_id" @invalid('form.role_id') value="{{ $r->id }}" class="mt-0.5 ui-check">
                                <span class="min-w-0">
                                    <span>{{ $r->name }}</span>
                                    <span class="ml-1 text-xs text-muted-foreground">{{ $r->is_owner ? 'all permissions' : count($r->effectivePermissions()).' permissions' }}</span>
                                    @if ($r->description)<br><span class="text-sm text-muted-foreground">{{ $r->description }}</span>@endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @unless (auth()->user()->isOwner())
                        <p class="mt-2 text-sm text-muted-foreground">Only roles that can do no more than yours are listed.</p>
                    @endunless
                    <x-ui.error for="form.role_id" />
                </div>

                <div>
                    <label for="u-password" class="ui-label">{{ $editingId ? 'New password' : 'Password' }}</label>
                    <input id="u-password" wire:model="form.password" @invalid('form.password') type="password" class="ui-field" autocomplete="new-password" placeholder="{{ $editingId ? 'Leave blank to keep current' : 'At least 10 characters' }}">
                    <x-ui.error for="form.password" />
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="form.is_active" @invalid('form.is_active') class="ui-check"> Active (can sign in)
                </label>
                <x-ui.error for="form.is_active" class="text-sm" />
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="user-form">{{ $editingId ? 'Save changes' : 'Add user' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
