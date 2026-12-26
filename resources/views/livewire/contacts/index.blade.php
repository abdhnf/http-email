<div>
    <x-ui.page-header title="Contacts"
        description="Everyone a broadcast can reach. Addresses are stored lowercased, and one address is one contact.">
        <x-slot:actions>
            <x-ui.button variant="secondary" wire:click="openLists">
                <x-ui.icon name="tag" class="size-4" /> Lists
                <span class="rounded-full bg-surface-2 px-1.5 text-[11px] tabular-nums text-muted">{{ count($lists) }}</span>
            </x-ui.button>
            @can('manage_contacts')
                <x-ui.button variant="secondary" :href="route('contacts.import')">
                    <x-ui.icon name="upload" class="size-4" /> Import
                </x-ui.button>
            @endcan
            <x-ui.button variant="secondary" :href="$exportUrl" x-on:click.prevent="window.location = $el.href">
                <x-ui.icon name="download" class="size-4" /> Export CSV
            </x-ui.button>
            @can('manage_contacts')
                <x-ui.button wire:click="create"><x-ui.icon name="plus" class="size-4" /> Add contact</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @can('manage_contacts')
        {{-- The import template, reachable without leaving the contacts page. --}}
        <x-ui.card class="mb-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="flex items-center gap-2 text-[14px] font-semibold">
                        <x-ui.icon name="template" class="size-4 text-accent" /> Import template
                    </p>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-muted">
                        Headers, sample rows and a <span class="font-mono">Guide</span> sheet in one file.
                        Grey columns are standard, blue columns are custom.
                    </p>
                    <ul class="mt-2.5 flex flex-wrap items-center gap-1.5" aria-label="Import template columns">
                        @foreach ($templateColumns as $column)
                            <li @class([
                                'rounded px-1.5 py-0.5 text-[11.5px]',
                                'bg-accent-soft font-medium text-accent' => $column['custom'],
                                'bg-surface-2 text-muted' => ! $column['custom'],
                            ])>{{ $column['key'] }}{{ $column['key'] === 'email' ? ' *' : '' }}</li>
                        @endforeach
                        <li class="rounded bg-accent-soft px-1.5 py-0.5 text-[11.5px] text-accent">+ your own columns</li>
                    </ul>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <x-ui.button variant="secondary" :href="route('contacts.template')" x-on:click.prevent="window.location = $el.href">
                        <x-ui.icon name="download" class="size-4" /> Download .xlsx
                    </x-ui.button>
                    <x-ui.button variant="ghost" :href="route('contacts.template.csv')" x-on:click.prevent="window.location = $el.href">
                        CSV
                    </x-ui.button>
                </div>
            </div>
        </x-ui.card>
    @endcan

    {{-- Status tabs --}}
    <div class="rz-cat-pills mb-4" role="group" aria-label="Filter">
        @foreach (['' => 'All'] + array_combine(\App\Models\Contact::STATUSES, array_map('ucfirst', \App\Models\Contact::STATUSES)) as $value => $label)
            <button type="button" wire:click="$set('status', '{{ $value }}')" @class(['rz-cat-pill', 'is-active' => $status === $value]) aria-pressed="{{ $status === $value ? 'true' : 'false' }}">
                {{ $label }}
                <span class="text-[11px] tabular-nums">{{ number_format($value === '' ? $counts->sum() : ($counts[$value] ?? 0)) }}</span>
            </button>
        @endforeach
    </div>

    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="relative sm:w-80">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
            <input wire:model.live.debounce.400ms="search" type="search" class="form-control pl-9" placeholder="Search address, name or custom field" aria-label="Search contacts">
        </div>
        <div class="grid grid-cols-2 gap-2 sm:flex">
            <select wire:model.live="list" class="form-select sm:w-44" aria-label="List">
                <option value="">All lists</option>
                @foreach ($lists as $l)
                    <option value="{{ $l->id }}">{{ $l->name }} ({{ $l->contacts_count }})</option>
                @endforeach
            </select>
            <select wire:model.live="range" class="form-select sm:w-40" aria-label="Time range">
                <option value="">Any time</option>
                <option value="1h">Last hour</option>
                <option value="24h">Last 24 hours</option>
                <option value="7d">Last 7 days</option>
                <option value="30d">Last 30 days</option>
            </select>
        </div>
        @if ($search || $status || $list || $range)
            <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear filters</x-ui.button>
        @endif
        <span class="text-[13px] text-muted sm:ml-auto">{{ number_format($contacts->total()) }} of {{ number_format($total) }} {{ Str::plural('contact', $total) }}</span>
    </div>

    @can('manage_contacts')
        @if (count($selected) > 0)
            <div class="mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-accent/30 bg-accent-soft px-4 py-2.5">
                <p class="text-[13px] font-medium text-accent">{{ count($selected) }} dipilih</p>
                <select wire:model="bulkListId" @invalid('bulkListId') class="form-select h-8 pointer-coarse:h-11 w-44 py-0 text-[13px]" aria-label="Choose a list">
                    <option value="">Choose a list…</option>
                    @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                </select>
                <x-ui.button variant="secondary" size="sm" wire:click="bulkAddToList">Add to list</x-ui.button>
                <x-ui.button variant="secondary" size="sm" wire:click="bulkUnsubscribe" wire:confirm="Unsubscribe {{ count($selected) }} selected {{ Str::plural('contact', count($selected)) }}?">Unsubscribe</x-ui.button>
                <x-ui.button variant="danger" size="sm" wire:click="bulkDelete" wire:confirm="Delete {{ count($selected) }} selected {{ Str::plural('contact', count($selected)) }}? This cannot be undone.">Delete</x-ui.button>
                <x-ui.button variant="ghost" size="sm" wire:click="clearSelection">Cancel</x-ui.button>
                <x-ui.error for="bulkListId" class="text-[12.5px]" />
            </div>
        @endif
    @endcan

    <x-ui.card :padding="false" class="relative overflow-x-auto">
        @if ($contacts->isEmpty())
            @php $filtered = $total > 0 && ($search || $status || $list || $range); @endphp
            <x-ui.empty :title="$filtered ? 'No contacts match' : 'No contacts yet'"
                :description="$filtered ? 'Change the search or the filters to see more.' : 'Import a spreadsheet or add contacts by hand. Every broadcast picks its audience from here.'">
                @if (! $filtered && auth()->user()->can('manage_contacts'))
                    <x-ui.button :href="route('contacts.import')"><x-ui.icon name="upload" class="size-4" /> Import contacts</x-ui.button>
                @endif
            </x-ui.empty>
        @else
            {{-- Phones: one card per contact --}}
            <ul class="divide-y divide-line md:hidden">
                @foreach ($contacts as $c)
                    <li wire:key="m-{{ $c->id }}" class="px-4 py-3">
                        <div class="flex items-start gap-3">
                            @can('manage_contacts')
                                <input type="checkbox" wire:model.live="selected" value="{{ $c->id }}"
                                       class="mt-1 size-4 shrink-0 form-check-input" aria-label="Select {{ $c->email }}">
                            @endcan
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[14px] font-medium">{{ $c->email }}</p>
                                <p class="truncate text-[13px] text-muted">{{ $c->name ?: 'No name' }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px] text-muted">
                                    <x-ui.status :status="$c->status" />
                                    @foreach ($c->lists as $l)<span class="rounded bg-surface-2 px-1.5">{{ $l->name }}</span>@endforeach
                                    @foreach (array_slice($c->custom ?? [], 0, 2) as $k => $v)<span class="truncate">{{ $k }}: {{ $v }}</span>@endforeach
                                </div>
                            </div>
                            @can('manage_contacts')
                                <div class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" wire:click="toggleStatus({{ $c->id }})"
                                            class="grid size-8 pointer-coarse:size-11 place-items-center rounded-control text-muted hover:bg-surface-2 hover:text-ink"
                                            title="{{ $c->isSubscribed() ? 'Unsubscribe' : 'Subscribe again' }}"
                                            aria-label="{{ $c->isSubscribed() ? 'Unsubscribe' : 'Subscribe again' }} {{ $c->email }}">
                                        <x-ui.icon name="power" class="size-4" />
                                    </button>
                                    <button type="button" wire:click="edit({{ $c->id }})" class="grid size-8 pointer-coarse:size-11 place-items-center rounded-control text-muted hover:bg-surface-2 hover:text-ink" aria-label="Edit {{ $c->email }}">
                                        <x-ui.icon name="settings" class="size-4" />
                                    </button>
                                    <button type="button" wire:click="delete({{ $c->id }})" wire:confirm="Delete {{ $c->email }}?" class="grid size-8 pointer-coarse:size-11 place-items-center rounded-control text-muted hover:bg-bad-soft hover:text-bad" aria-label="Delete {{ $c->email }}">
                                        <x-ui.icon name="trash" class="size-4" />
                                    </button>
                                </div>
                            @endcan
                        </div>
                    </li>
                @endforeach
            </ul>

            <table class="table min-w-[760px] max-md:hidden">
                <thead>
                    <tr>
                        @can('manage_contacts')
                            <th class="w-12">
                                <input type="checkbox" @checked($allSelected) wire:click="togglePageSelection(@js($pageIds))"
                                       class="form-check-input" aria-label="Select every contact on this page">
                            </th>
                        @endcan
                        <th>Contact</th>
                        <th>Status</th>
                        <th>Lists</th>
                        <th>Custom</th>
                        <th class="text-right">Added</th>
                        @can('manage_contacts')<th><span class="sr-only">Actions</span></th>@endcan
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contacts as $c)
                        <tr wire:key="c-{{ $c->id }}" @class([
                            'border-t border-line transition-colors hover:bg-surface-2/60',
                            'bg-accent-soft/40' => in_array($c->id, $selected, true),
                        ])>
                            @can('manage_contacts')
                                <td>
                                    <input type="checkbox" wire:model.live="selected" value="{{ $c->id }}"
                                           class="form-check-input" aria-label="Select {{ $c->email }}">
                                </td>
                            @endcan
                            <td class="max-w-72 min-w-0">
                                <p class="truncate font-medium">{{ $c->email }}</p>
                                <p class="truncate text-[12px] text-muted">{{ $c->name ?: 'No name' }}</p>
                            </td>
                            <td><x-ui.status :status="$c->status" /></td>
                            <td>
                                @forelse ($c->lists as $l)
                                    <span class="mr-1 inline-block rounded bg-surface-2 px-1.5 py-0.5 text-[11.5px] text-muted">{{ $l->name }}</span>
                                @empty
                                    <span class="text-muted">No list</span>
                                @endforelse
                            </td>
                            <td class="max-w-64 text-[12.5px] text-muted">
                                @if (! empty($c->custom))
                                    <span class="line-clamp-1" title="{{ collect($c->custom)->map(fn ($v, $k) => $k.': '.$v)->implode(' · ') }}">
                                        {{ collect($c->custom)->take(2)->map(fn ($v, $k) => $k.': '.$v)->implode(' · ') }}
                                    </span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-right text-muted" title="{{ $c->created_at }}">{{ $c->created_at->diffForHumans() }}</td>
                            @can('manage_contacts')
                                <td class="whitespace-nowrap text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <x-ui.button variant="ghost" size="sm" wire:click="toggleStatus({{ $c->id }})">
                                            {{ $c->isSubscribed() ? 'Unsubscribe' : 'Subscribe' }}
                                        </x-ui.button>
                                        <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $c->id }})">Edit</x-ui.button>
                                        <button type="button" wire:click="delete({{ $c->id }})" wire:confirm="Delete {{ $c->email }}?" class="grid size-8 pointer-coarse:size-11 place-items-center rounded-control text-muted hover:bg-bad-soft hover:text-bad" aria-label="Delete {{ $c->email }}">
                                            <x-ui.icon name="trash" class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-ui.card>

    <div class="mt-4">{{ $contacts->links() }}</div>

    {{-- Lists dialog --}}
    @if ($showLists)
        <x-ui.modal title="Lists" close="$set('showLists', false)">
            @can('manage_contacts')
                <form wire:submit="createList" class="flex items-end gap-2 border-b border-line pb-4">
                    <div class="min-w-0 flex-1">
                        <label for="lst-name" class="form-label">New list</label>
                        <input id="lst-name" wire:model="listName" @invalid('listName') class="form-control" placeholder="Newsletter November" autocomplete="off">
                        <x-ui.error for="listName" />
                    </div>
                    <x-ui.button type="submit" class="shrink-0"><x-ui.icon name="plus" class="size-4" /> Create</x-ui.button>
                </form>
            @endcan

            <div class="pt-2">
                @forelse ($lists as $l)
                    <div class="flex items-center justify-between gap-3 border-t border-line py-2.5 first:border-t-0">
                        <div class="min-w-0">
                            <p class="truncate text-[14px] font-medium">{{ $l->name }}</p>
                            <p class="text-[12px] text-muted">{{ $l->contacts_count }} {{ Str::plural('contact', $l->contacts_count) }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <x-ui.button variant="secondary" size="sm" wire:click="showListContacts({{ $l->id }})">
                                <x-ui.icon name="eye" class="size-3.5" /> View
                            </x-ui.button>
                            @can('manage_contacts')
                                <button type="button" wire:click="deleteList({{ $l->id }})"
                                        wire:confirm="Delete list {{ $l->name }}? Its contacts stay, only the grouping is removed."
                                        class="grid size-8 pointer-coarse:size-11 place-items-center rounded-control text-muted hover:bg-bad-soft hover:text-bad" aria-label="Delete list {{ $l->name }}">
                                    <x-ui.icon name="trash" class="size-4" />
                                </button>
                            @endcan
                        </div>
                    </div>
                @empty
                    <p class="px-1 py-6 text-center text-[13px] text-muted">
                        No lists yet. A broadcast uses a list to pick its audience.
                    </p>
                @endforelse
            </div>
        </x-ui.modal>
    @endif

    {{-- Contact dialog --}}
    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit contact' : 'Add contact'" close="$set('showForm', false)" wide>
            <form wire:submit="save" class="space-y-4">
                <div>
                    <label for="ct-email" class="form-label">Email</label>
                    <input id="ct-email" wire:model="form.email" @invalid('form.email') class="form-control" type="email" placeholder="name@example.com" autocomplete="off" required>
                    <x-ui.error for="form.email" />
                </div>
                <div>
                    <label for="ct-name" class="form-label">Name <span class="font-normal text-muted">(optional, used in templates as &#123;&#123; name &#125;&#125;)</span></label>
                    <input id="ct-name" wire:model="form.name" @invalid('form.name') class="form-control" placeholder="Raka Pratama" autocomplete="off">
                    <x-ui.error for="form.name" />
                </div>
                <div>
                    <label for="ct-list" class="form-label">List</label>
                    <select id="ct-list" wire:model="form.list_id" @invalid('form.list_id') class="form-select">
                        <option value="">No list</option>
                        @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                    </select>
                    <x-ui.error for="form.list_id" />
                </div>

                <div class="border-t border-line pt-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-[13px] font-medium">Custom fields</p>
                            <p class="text-[12px] leading-relaxed text-muted">Each one becomes a template variable, e.g. <span class="font-mono">&#123;&#123; city &#125;&#125;</span>. Names are saved in lowercase with underscores.</p>
                        </div>
                        <x-ui.button type="button" variant="ghost" size="sm" wire:click="addCustomRow" class="shrink-0">Add</x-ui.button>
                    </div>

                    <div class="mt-3 space-y-2">
                        @foreach ($customRows as $i => $row)
                            <div wire:key="custom-{{ $i }}">
                                <div class="grid grid-cols-[6.5rem_minmax(0,1fr)_2.25rem] items-start gap-2">
                                    <input wire:model="customRows.{{ $i }}.key" @invalid('customRows.'.$i.'.key') list="custom-keys"
                                           class="form-control h-9 min-w-0 px-2 font-mono text-[12px]"
                                           placeholder="city" aria-label="Name of custom field {{ $i + 1 }}">
                                    <input wire:model="customRows.{{ $i }}.value"
                                           class="form-control h-9 min-w-0 px-2 text-[13px]"
                                           placeholder="Bandung" aria-label="Value of custom field {{ $i + 1 }}">
                                    <button type="button" wire:click="removeCustomRow({{ $i }})"
                                            class="grid size-9 pointer-coarse:size-11 place-items-center rounded-control text-muted hover:bg-bad-soft hover:text-bad"
                                            aria-label="Remove custom field {{ $i + 1 }}">
                                        <x-ui.icon name="x" class="size-4" />
                                    </button>
                                </div>
                                <x-ui.error :for="'customRows.'.$i.'.key'" class="mt-1 text-[12.5px]" />
                            </div>
                        @endforeach
                    </div>

                    <x-ui.error for="customRows" class="mt-2 text-[12.5px]" />

                    @if ($customKeys !== [])
                        <datalist id="custom-keys">
                            @foreach ($customKeys as $key)<option value="{{ $key }}"></option>@endforeach
                        </datalist>
                        <p class="mt-2 text-[12px] text-muted">Names already in use: {{ implode(', ', array_slice($customKeys, 0, 6)) }}{{ count($customKeys) > 6 ? ', …' : '' }}</p>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                    <x-ui.button type="submit">{{ $editingId ? 'Save changes' : 'Add contact' }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
