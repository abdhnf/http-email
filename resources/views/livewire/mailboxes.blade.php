<div>
    <x-ui.page-header title="Mailboxes" description="Addresses that receive mail, and who can open them. Only members can read a mailbox, whatever their role.">
        <x-slot:actions>
            <x-ui.button wire:click="create"><x-ui.icon name="plus" class="size-4" /> Add mailbox</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @unless ($receiving)
        <p class="mb-4 rounded-card border border-warn/30 bg-warn-soft px-5 py-3.5 text-sm text-warn">
            Receiving is off: <code class="font-mono">MAILROUTE_INBOUND_SECRET</code> is not set on the server. See <code class="font-mono">workers/inbound/README.md</code>.
        </p>
    @endunless

    @forelse ($domains as $domain => $mailboxes)
        <section wire:key="d-{{ $domain }}" class="mb-8" aria-labelledby="domain-{{ $loop->index }}">
            <h2 id="domain-{{ $loop->index }}" class="mb-3 text-[15px] font-semibold">{{ $domain }}</h2>
            <x-ui.card :padding="false" class="overflow-hidden">
                <ul class="divide-y divide-line">
                    @foreach ($mailboxes as $m)
                        <li wire:key="mb-{{ $m->id }}" class="flex flex-col gap-3 px-4 py-4 sm:px-6 md:flex-row md:items-center">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="break-all text-[14px] font-medium">{{ $m->address }}</span>
                                    @unless ($m->is_active)<x-ui.badge>Inactive</x-ui.badge>@endunless
                                </p>
                                <p class="mt-0.5 text-[13px] text-muted">
                                    @if ($m->members->isEmpty())
                                        <span class="text-warn">Nobody can read this mailbox yet</span>
                                    @else
                                        {{ $m->members->sortBy('name')->map(fn ($u) => $u->name.($u->pivot->can_reply ? '' : ' (read only)'))->implode(', ') }}
                                    @endif
                                </p>
                            </div>
                            <p class="shrink-0 text-[13px] tabular-nums text-muted">{{ number_format($m->inbound_emails_count) }} {{ Str::plural('email', $m->inbound_emails_count) }}</p>
                            <div class="flex shrink-0 gap-1">
                                <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $m->id }})" aria-label="Edit {{ $m->address }}">Edit</x-ui.button>
                                @if ($m->inbound_emails_count === 0)
                                    <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $m->id }})" wire:confirm="Remove {{ $m->address }}? New mail to it will be refused." aria-label="Remove {{ $m->address }}" class="text-bad hover:bg-bad-soft hover:text-bad">Remove</x-ui.button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        </section>
    @empty
        <x-ui.card :padding="false">
            <x-ui.empty title="No mailboxes yet" description="Add the first address before pointing Cloudflare Email Routing at the Worker, so its mail is not refused." />
        </x-ui.card>
    @endforelse

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit mailbox' : 'Add mailbox'" close="$set('showForm', false)">
            <form id="mailbox-form" wire:submit="save" class="space-y-4">
                <div>
                    <label for="mb-address" class="form-label">Address</label>
                    <input id="mb-address" wire:model="address" type="email" class="form-control" autocomplete="off" placeholder="info@example.com" @disabled($editingId) aria-describedby="mb-address-help">
                    <p id="mb-address-help" class="mt-1.5 text-[12.5px] text-muted">{{ $editingId ? 'The address cannot be changed. Add a new mailbox for another address.' : 'The full address. info@ on two domains is two mailboxes.' }}</p>
                    @error('address') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="mb-name" class="form-label">Sender name <span class="font-normal text-muted">(optional)</span></label>
                    <input id="mb-name" wire:model="display_name" class="form-control" autocomplete="off">
                    <p class="mt-1.5 text-[12.5px] text-muted">Shown to people who get a reply from this mailbox.</p>
                    @error('display_name') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>

                {{-- A fieldset is as wide as its content unless told otherwise. --}}
                <fieldset class="min-w-0">
                    <legend class="form-label">Access</legend>
                    <ul class="divide-y divide-line rounded-xl border border-line">
                        @foreach ($users as $u)
                            <li wire:key="a-{{ $u->id }}" class="flex items-center gap-3 px-3 py-2.5">
                                <label for="access-{{ $u->id }}" class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium">{{ $u->name }}</span>
                                    <span class="block truncate text-[12.5px] text-muted">{{ $u->email }}@unless ($u->can('view_inbox')) · role cannot open the inbox @endunless</span>
                                </label>
                                <select id="access-{{ $u->id }}" wire:model="access.{{ $u->id }}" class="form-select w-36 shrink-0">
                                    <option value="none">No access</option>
                                    <option value="read">Read only</option>
                                    <option value="reply">Read and reply</option>
                                </select>
                            </li>
                        @endforeach
                    </ul>
                    @error('access.*') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </fieldset>

                <div>
                    <label for="mb-telegram" class="form-label">Telegram chat ID <span class="font-normal text-muted">(optional)</span></label>
                    <input id="mb-telegram" wire:model="telegram_chat_id" class="form-control" autocomplete="off">
                    <p class="mt-1.5 text-[12.5px] text-muted">Gets the sender, subject and a link for every new email, never the content. The bot token is under Settings.</p>
                    @error('telegram_chat_id') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>

                <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="form-check-input"> Active (receives mail)</label>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="mailbox-form">{{ $editingId ? 'Save changes' : 'Add mailbox' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
