<div>
    <x-ui.page-header title="Mailboxes" description="Addresses that receive mail, and who can open them. Only members can read a mailbox, whatever their role.">
        <x-slot:actions>
            <x-ui.button wire:click="create"><x-ui.icon name="plus" /> Add mailbox</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @unless ($receiving)
        <p class="mb-4 ui-alert bg-warn-soft text-warn">
            Receiving is off: <code class="font-mono">MAILROUTE_INBOUND_SECRET</code> is not set on the server and no Worker is active. See <code class="font-mono">workers/inbound/README.md</code>.
        </p>
    @endunless

    @forelse ($domains as $domain => $mailboxes)
        <section wire:key="d-{{ $domain }}" class="mb-8" aria-labelledby="domain-{{ $loop->index }}">
            <div class="mb-3">
                <h2 id="domain-{{ $loop->index }}" class="break-all text-base">{{ $domain }}</h2>
                @if ($servedBy[$domain]?->worker)
                    <p class="mt-0.5 text-sm text-muted-foreground">Received by {{ $servedBy[$domain]->name() }}</p>
                @elseif ($servedBy[$domain])
                    <p class="mt-0.5 text-sm text-muted-foreground">Received by the built-in Worker, if the domain is in its Cloudflare account</p>
                @elseif ($receiving)
                    <p class="mt-2 ui-alert bg-warn-soft text-warn">No connected Worker receives mail for this domain yet. @can('manage_settings')<a href="{{ route('inbound-workers') }}" wire:navigate class="link-underline">Add the domain to a Worker</a>@else Ask somebody who can manage settings to add the domain to a Worker @endcan and deploy it.</p>
                @endif
            </div>
            <x-ui.card :padding="false" class="overflow-hidden">
                <ul class="divide-y divide-border">
                    @foreach ($mailboxes as $m)
                        <li wire:key="mb-{{ $m->id }}" class="flex flex-col gap-3 px-4 py-4 sm:px-6 md:flex-row md:items-center">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="break-all text-sm">{{ $m->address }}</span>
                                    @unless ($m->is_active)<x-ui.badge>Inactive</x-ui.badge>@endunless
                                </p>
                                <p class="mt-0.5 text-sm text-muted-foreground">
                                    @if ($m->members->isEmpty())
                                        <span class="text-warn">Nobody can read this mailbox yet</span>
                                    @else
                                        {{ $m->members->sortBy('name')->map(fn ($u) => $u->name.($u->pivot->can_reply ? '' : ' (read only)'))->implode(', ') }}
                                    @endif
                                </p>
                            </div>
                            <p class="shrink-0 text-sm tabular-nums text-muted-foreground">{{ number_format($m->inbound_emails_count) }} {{ Str::plural('email', $m->inbound_emails_count) }}</p>
                            <div class="flex shrink-0 gap-1">
                                <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $m->id }})" aria-label="Edit {{ $m->address }}">Edit</x-ui.button>
                                @if ($m->inbound_emails_count === 0)
                                    <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $m->id }})" wire:confirm="Remove {{ $m->address }}? New mail to it will be refused." aria-label="Remove {{ $m->address }}" class="text-bad">Remove</x-ui.button>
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
                    <label for="mb-address" class="ui-label">Address</label>
                    <input id="mb-address" wire:model="address" @invalid('address', 'mb-address-help') type="email" class="ui-field" autocomplete="off" placeholder="info@example.com" @disabled($editingId)>
                    <p id="mb-address-help" class="mt-1.5 text-sm text-muted-foreground">{{ $editingId ? 'The address cannot be changed. Add a new mailbox for another address.' : 'The full address. info@ on two domains is two mailboxes.' }}</p>
                    <x-ui.error for="address" />
                </div>
                <div>
                    <label for="mb-name" class="ui-label">Sender name <span class="text-muted-foreground">(optional)</span></label>
                    <input id="mb-name" wire:model="display_name" @invalid('display_name') class="ui-field" autocomplete="off">
                    <p class="mt-1.5 text-sm text-muted-foreground">Shown to people who get a reply from this mailbox.</p>
                    <x-ui.error for="display_name" />
                </div>

                {{-- A fieldset is as wide as its content unless told otherwise. --}}
                <fieldset class="min-w-0">
                    <legend class="ui-label">Access</legend>
                    <ul class="divide-y divide-border rounded-lg border border-border">
                        @foreach ($users as $u)
                            <li wire:key="a-{{ $u->id }}" class="flex items-center gap-3 px-3 py-2.5">
                                <label for="access-{{ $u->id }}" class="min-w-0 flex-1">
                                    <span class="block truncate text-sm">{{ $u->name }}</span>
                                    <span class="block truncate text-sm text-muted-foreground">{{ $u->email }}@unless ($u->can('view_inbox')) · role cannot open the inbox @endunless</span>
                                </label>
                                <x-ui.select :id="'access-'.$u->id" wire:model="access.{{ $u->id }}" class="w-36 shrink-0" :options="$this::ACCESS" />
                            </li>
                        @endforeach
                    </ul>
                    @if ($editingId)<p class="mt-1.5 text-sm text-muted-foreground">Members see in their inbox who was added and by whom. Somebody you remove is told too.</p>@endif
                    <x-ui.error for="access.*" />
                </fieldset>

                <fieldset class="min-w-0">
                    <legend class="ui-label">Telegram notifications <span class="text-muted-foreground">(optional)</span></legend>
                    <p class="text-sm text-muted-foreground">A message for every new email, with links to open it.</p>
                    @unless ($hasBot)
                        <p class="mt-3 ui-alert bg-warn-soft text-warn">There is no bot token yet, so nothing is sent. Add it under Settings, Inbox.</p>
                    @endunless

                    <div class="mt-3 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="mb-telegram" class="ui-label">Chat ID</label>
                            <input id="mb-telegram" wire:model.live.blur="telegram_chat_id" @invalid('telegram_chat_id', 'mb-telegram-help') class="ui-field font-mono text-sm" autocomplete="off">
                            <x-ui.error for="telegram_chat_id" />
                        </div>
                        <div>
                            <label for="mb-topic" class="ui-label">Topic ID</label>
                            <input id="mb-topic" wire:model="telegram_topic_id" @invalid('telegram_topic_id', 'mb-topic-help') inputmode="numeric" class="ui-field font-mono text-sm" autocomplete="off">
                            <p id="mb-topic-help" class="mt-1.5 text-sm text-muted-foreground">Empty = General.</p>
                            <x-ui.error for="telegram_topic_id" />
                        </div>
                    </div>
                    <div id="mb-telegram-help" class="mt-3 space-y-1.5 text-sm text-muted-foreground">
                        <p>A group ID starts with a minus sign. It changes when the group becomes a supergroup, for example when you turn on Topics. A new chat ID clears the topic ID.</p>
                        <p>Everyone in a group can see all of its topics. For different readers, use separate groups.</p>
                        @if ($editingId)<p>Members see in their inbox when mail goes to another chat.</p>@endif
                    </div>

                    <div class="mt-4 flex items-start gap-2.5">
                        <input id="mb-content" type="checkbox" wire:model="telegram_content" aria-describedby="mb-content-help" class="ui-check mt-0.5">
                        <div class="min-w-0">
                            <label for="mb-content" class="cursor-pointer text-sm">Include the text of the email</label>
                            <p id="mb-content-help" class="mt-0.5 text-sm text-muted-foreground">Everyone in the chat can read it, also without access to this mailbox. Telegram keeps its copy when the email is deleted here.</p>
                        </div>
                    </div>

                    @if ($hasBot)
                        <div class="mt-4 flex flex-wrap gap-2">
                            @if (trim($telegram_topic_id) === '')
                                <x-ui.button variant="secondary" size="sm" wire:key="create-topic" wire:click="createTopic" wire:loading.attr="disabled" wire:target="createTopic, testTelegram">
                                    <span wire:loading.remove wire:target="createTopic">Create topic</span>
                                    <span wire:loading wire:target="createTopic">Creating…</span>
                                </x-ui.button>
                            @endif
                            <x-ui.button variant="secondary" size="sm" wire:key="test-telegram" wire:click="testTelegram" wire:loading.attr="disabled" wire:target="createTopic, testTelegram">
                                <span wire:loading.remove wire:target="testTelegram">Send test message</span>
                                <span wire:loading wire:target="testTelegram">Sending…</span>
                            </x-ui.button>
                        </div>
                    @endif
                    <x-ui.outcome :result="$telegramResult" class="mt-3" />
                </fieldset>

                <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="ui-check"> Active (receives mail)</label>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="mailbox-form">{{ $editingId ? 'Save changes' : 'Add mailbox' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
