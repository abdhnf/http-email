<div>
    <x-ui.page-header title="Roles & permissions" description="Create roles and pick exactly what they can do. Changes apply to every user with that role right away.">
        <x-slot:actions>
            <x-ui.button wire:click="create"><x-ui.icon name="plus" /> New role</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @foreach ($roles as $role)
            @php $perms = $role->effectivePermissions(); @endphp
            <x-ui.card wire:key="role-{{ $role->id }}" class="flex flex-col">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h2 class="text-base">{{ $role->name }}</h2>
                            @if ($role->is_owner)<x-ui.badge tone="info">Built-in</x-ui.badge>@endif
                        </div>
                        <p class="mt-1 text-sm text-muted-foreground">{{ $role->description ?: 'No description' }}</p>
                    </div>
                    <span class="shrink-0 text-xs text-muted-foreground">{{ $role->users_count }} {{ Str::plural('user', $role->users_count) }}</span>
                </div>

                <div class="mt-4 flex items-center gap-3">
                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-primary" style="width: {{ count($perms) / count(\App\Auth\Permission::ALL) * 100 }}%"></div>
                    </div>
                    <span class="text-xs tabular-nums text-muted-foreground">{{ count($perms) }}/{{ count(\App\Auth\Permission::ALL) }}</span>
                </div>

                <div class="mt-4 flex flex-1 flex-wrap content-start gap-1.5">
                    @foreach ($perms as $p)
                        <x-ui.badge>{{ \App\Auth\Permission::label($p) }}</x-ui.badge>
                    @endforeach
                </div>

                <div class="mt-5 flex gap-1 border-t border-border pt-3">
                    @if (! auth()->user()->canGrantRole($role))
                        <p class="text-sm text-muted-foreground">Can do more than your role, so you cannot change it.</p>
                    @else
                        @unless ($role->is_owner)
                            <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $role->id }})">Edit</x-ui.button>
                        @endunless
                        <x-ui.button variant="ghost" size="sm" wire:click="duplicate({{ $role->id }})">Duplicate</x-ui.button>
                        @unless ($role->is_owner)
                            <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $role->id }})" wire:confirm="Delete the {{ $role->name }} role?" class="ml-auto text-bad">Delete</x-ui.button>
                        @endunless
                    @endif
                </div>
            </x-ui.card>
        @endforeach
    </div>

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit role' : 'New role'" close="$set('showForm', false)" wide>
            <form id="role-form" wire:submit="save" class="space-y-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="r-name" class="ui-label">Name</label>
                        <input id="r-name" wire:model="name" @invalid('name') class="ui-field" placeholder="e.g. Support">
                        <x-ui.error for="name" />
                    </div>
                    <div>
                        <label for="r-desc" class="ui-label">Description</label>
                        <input id="r-desc" wire:model="description" class="ui-field" placeholder="What this role is for">
                    </div>
                </div>

                @unless (auth()->user()->isOwner())
                    <p class="text-sm text-muted-foreground">You can only grant permissions that you have yourself.</p>
                @endunless
                <x-ui.error for="permissions.*" />

                <div class="space-y-4">
                    @foreach ($groups as $group => $items)
                        @php $allOn = array_diff(array_keys($items), $permissions) === []; @endphp
                        <div wire:key="g-{{ $group }}" class="overflow-hidden rounded-lg border border-border">
                            <div class="flex items-center justify-between bg-muted px-4 py-2.5">
                                <p class="text-sm">{{ $group }}</p>
                                <button type="button" wire:click="toggleGroup('{{ $group }}')" class="text-sm link-underline">{{ $allOn ? 'Clear all' : 'Select all' }}</button>
                            </div>
                            @foreach ($items as $key => [$label, $desc])
                                <label wire:key="p-{{ $key }}" class="flex cursor-pointer items-start gap-3 border-t border-border px-4 py-3 text-sm hover:bg-accent">
                                    <input type="checkbox" wire:model.live="permissions" value="{{ $key }}" class="mt-0.5 ui-check">
                                    <span><span>{{ $label }}</span><br><span class="text-sm text-muted-foreground">{{ $desc }}</span></span>
                                </label>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="role-form">Save role</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
