<div>
    <x-ui.page-header eyebrow="Audience" title="Contacts"
        description="Everyone a broadcast can reach. Addresses are stored lowercased, and one address is one contact.">
        <x-slot:actions>
            @can('manage_contacts')
                <x-ui.button variant="secondary" :href="route('contacts.import')">
                    <x-ui.icon name="upload" class="size-4" /> Import
                </x-ui.button>
            @endcan
            @can('view_contacts')
                <x-ui.button variant="secondary" :href="$exportUrl" x-on:click.prevent="window.location = $el.href">
                    <x-ui.icon name="download" class="size-4" /> Export CSV
                </x-ui.button>
            @endcan
            @can('manage_contacts')
                <x-ui.button wire:click="create"><x-ui.icon name="plus" class="size-4" /> Add contact</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Status tabs --}}
    <div class="-mx-4 mb-4 flex gap-1 overflow-x-auto border-b border-line px-4 [scrollbar-width:none] sm:mx-0 sm:px-0 [&::-webkit-scrollbar]:hidden">
        @foreach (['' => 'All'] + array_combine(\App\Models\Contact::STATUSES, array_map('ucfirst', \App\Models\Contact::STATUSES)) as $value => $label)
            <button type="button" wire:click="$set('status', '{{ $value }}')" @class([
                '-mb-px flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-[13.5px] transition-colors',
                'border-accent font-medium text-ink' => $status === $value,
                'border-transparent text-muted hover:text-ink' => $status !== $value,
            ])>
                {{ $label }}
                <span class="rounded-full bg-surface-2 px-1.5 text-[11px] tabular-nums text-muted">{{ number_format($value === '' ? $counts->sum() : ($counts[$value] ?? 0)) }}</span>
            </button>
        @endforeach
    </div>

    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="relative sm:w-80">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-subtle" />
            <input wire:model.live.debounce.400ms="search" type="search" class="field pl-9" placeholder="Search address, name or custom field" aria-label="Search contacts">
        </div>
        <select wire:model.live="list" class="field sm:w-52" aria-label="List">
            <option value="">All lists</option>
            @foreach ($lists as $l)
                <option value="{{ $l->id }}">{{ $l->name }} ({{ $l->contacts_count }})</option>
            @endforeach
        </select>
        @if ($search || $status || $list)
            <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear filters</x-ui.button>
        @endif
        <span class="text-[13px] text-muted sm:ml-auto">{{ number_format($contacts->total()) }} of {{ number_format($total) }} {{ Str::plural('contact', $total) }}</span>
    </div>

    {{-- Lists --}}
    @if ($lists->isNotEmpty())
        <div class="mb-4 flex flex-wrap items-center gap-1.5">
            <span class="eyebrow mr-1">Lists</span>
            @foreach ($lists as $l)
                <span @class([
                    'group inline-flex items-center gap-1 rounded-full border px-2.5 py-1 text-[12.5px]',
                    'border-accent bg-accent-soft text-accent' => $list === (string) $l->id,
                    'border-line text-muted' => $list !== (string) $l->id,
                ])>
                    <button type="button" wire:click="$set('list', '{{ $list === (string) $l->id ? '' : $l->id }}')" class="hover:underline">{{ $l->name }}</button>
                    <span class="tabular-nums opacity-60">{{ $l->contacts_count }}</span>
                    @can('manage_contacts')
                        <button type="button" wire:click="deleteList({{ $l->id }})"
                                wire:confirm="Delete list {{ $l->name }}? The contacts stay, only the grouping is removed."
                                class="ml-0.5 grid size-4 place-items-center rounded-full opacity-0 transition-opacity hover:bg-bad-soft hover:text-bad group-hover:opacity-100 focus-visible:opacity-100"
                                aria-label="Delete list {{ $l->name }}">
                            <x-ui.icon name="x" class="size-3" />
                        </button>
                    @endcan
                </span>
            @endforeach
            @can('manage_contacts')
                <button type="button" wire:click="$set('showListForm', true)" class="inline-flex items-center gap-1 rounded-full border border-dashed border-line px-2.5 py-1 text-[12.5px] text-muted hover:border-accent hover:text-accent">
                    <x-ui.icon name="plus" class="size-3" /> New list
                </button>
            @endcan
        </div>
    @else
        @can('manage_contacts')
            <div class="mb-4">
                <x-ui.button variant="ghost" size="sm" wire:click="$set('showListForm', true)">
                    <x-ui.icon name="plus" class="size-4" /> Create your first list
                </x-ui.button>
            </div>
        @endcan
    @endif

    <x-ui.card :padding="false" class="relative overflow-x-auto">
        @if ($contacts->isEmpty())
            <x-ui.empty title="No contacts yet"
                :description="($search || $status || $list) ? 'Try different filters.' : 'Import a spreadsheet or add contacts by hand. Every broadcast picks its audience from here.'">
                @can('manage_contacts')
                    <x-ui.button :href="route('contacts.import')"><x-ui.icon name="upload" class="size-4" /> Import contacts</x-ui.button>
                @endcan
            </x-ui.empty>
        @else
            {{-- Phones: one card per contact --}}
            <ul class="divide-y divide-line md:hidden">
                @foreach ($contacts as $c)
                    <li wire:key="m-{{ $c->id }}" class="px-4 py-3">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[14px] font-medium">{{ $c->email }}</p>
                                <p class="truncate text-[13px] text-muted">{{ $c->name ?: '—' }}</p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px] text-muted">
                                    <x-ui.status :status="$c->status" />
                                    @foreach ($c->lists as $l)<span class="rounded bg-surface-2 px-1.5">{{ $l->name }}</span>@endforeach
                                    @foreach (array_slice($c->custom ?? [], 0, 2) as $k => $v)<span class="truncate">{{ $k }}: {{ $v }}</span>@endforeach
                                </div>
                            </div>
                            @can('manage_contacts')
                                <div class="flex shrink-0 items-center gap-0.5">
                                    <button type="button" wire:click="edit({{ $c->id }})" class="grid size-8 place-items-center rounded-[4px] text-muted hover:bg-surface-2 hover:text-ink" aria-label="Edit {{ $c->email }}">
                                        <x-ui.icon name="settings" class="size-4" />
                                    </button>
                                    <button type="button" wire:click="delete({{ $c->id }})" wire:confirm="Delete {{ $c->email }}?" class="grid size-8 place-items-center rounded-[4px] text-muted hover:bg-bad-soft hover:text-bad" aria-label="Delete {{ $c->email }}">
                                        <x-ui.icon name="trash" class="size-4" />
                                    </button>
                                </div>
                            @endcan
                        </div>
                    </li>
                @endforeach
            </ul>

            <table class="hidden w-full min-w-[760px] text-sm md:table">
                <thead>
                    <tr class="text-left text-[12px] text-muted">
                        <th class="px-6 py-3 font-medium">Contact</th>
                        <th class="px-3 py-3 font-medium">Status</th>
                        <th class="px-3 py-3 font-medium">Lists</th>
                        <th class="px-3 py-3 font-medium">Custom</th>
                        <th class="px-6 py-3 text-right font-medium">Added</th>
                        @can('manage_contacts')<th class="px-6 py-3"><span class="sr-only">Actions</span></th>@endcan
                    </tr>
                </thead>
                <tbody>
                    @foreach ($contacts as $c)
                        <tr wire:key="c-{{ $c->id }}" class="border-t border-line transition-colors hover:bg-surface-2/60">
                            <td class="max-w-72 px-6 py-3">
                                <p class="truncate font-medium">{{ $c->email }}</p>
                                <p class="truncate text-[12px] text-muted">{{ $c->name ?: '—' }}</p>
                            </td>
                            <td class="px-3 py-3"><x-ui.status :status="$c->status" /></td>
                            <td class="px-3 py-3">
                                @forelse ($c->lists as $l)
                                    <span class="mr-1 inline-block rounded bg-surface-2 px-1.5 py-0.5 text-[11.5px] text-muted">{{ $l->name }}</span>
                                @empty
                                    <span class="text-subtle">—</span>
                                @endforelse
                            </td>
                            <td class="max-w-64 px-3 py-3 text-[12.5px] text-muted">
                                @if (! empty($c->custom))
                                    <span class="line-clamp-1" title="{{ collect($c->custom)->map(fn ($v, $k) => $k.': '.$v)->implode(' · ') }}">
                                        {{ collect($c->custom)->take(2)->map(fn ($v, $k) => $k.': '.$v)->implode(' · ') }}
                                    </span>
                                @else
                                    <span class="text-subtle">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-6 py-3 text-right text-muted" title="{{ $c->created_at }}">{{ $c->created_at->diffForHumans() }}</td>
                            @can('manage_contacts')
                                <td class="whitespace-nowrap px-6 py-3 text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        <x-ui.button variant="ghost" size="sm" wire:click="toggleStatus({{ $c->id }})">
                                            {{ $c->isSubscribed() ? 'Unsubscribe' : 'Subscribe' }}
                                        </x-ui.button>
                                        <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $c->id }})">Edit</x-ui.button>
                                        <button type="button" wire:click="delete({{ $c->id }})" wire:confirm="Delete {{ $c->email }}?" class="grid size-8 place-items-center rounded-[4px] text-muted hover:bg-bad-soft hover:text-bad" aria-label="Delete {{ $c->email }}">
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

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit contact' : 'Add contact'" close="$set('showForm', false)">
            <form wire:submit="save" class="space-y-4">
                <div>
                    <label for="ct-email" class="label">Email</label>
                    <input id="ct-email" wire:model="form.email" class="field" type="email" placeholder="nama@contoh.com" autocomplete="off" required>
                    @error('form.email') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="ct-name" class="label">Name <span class="font-normal text-muted">(optional, used as @{{ name }})</span></label>
                    <input id="ct-name" wire:model="form.name" class="field" placeholder="Raka Pratama" autocomplete="off">
                    @error('form.name') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="ct-list" class="label">List</label>
                    <select id="ct-list" wire:model="form.list_id" class="field">
                        <option value="">No list</option>
                        @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                    </select>
                    @error('form.list_id') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                    <x-ui.button type="submit">{{ $editingId ? 'Save changes' : 'Add contact' }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif

    @if ($showListForm)
        <x-ui.modal title="New list" close="$set('showListForm', false)">
            <form wire:submit="createList" class="space-y-4">
                <div>
                    <label for="lt-name" class="label">Name</label>
                    <input id="lt-name" wire:model="listName" class="field" placeholder="Newsletter subscribers" required>
                    @error('listName') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    <p class="mt-1.5 text-[12.5px] text-muted">Lists are how a broadcast picks its audience.</p>
                </div>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" wire:click="$set('showListForm', false)">Cancel</x-ui.button>
                    <x-ui.button type="submit">Create list</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
