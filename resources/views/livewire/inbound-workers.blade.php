<div wire:poll.30s.visible>
    <x-ui.page-header title="Inbound Workers" description="Cloudflare Workers that hand mail to this server. A domain in another Cloudflare account needs a Worker there, with its own secret.">
        <x-slot:actions>
            <x-ui.button wire:click="create"><x-ui.icon name="plus" /> Add Worker</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false" class="overflow-hidden">
        <ul class="divide-y divide-border">
            @foreach ($workers as $status)
                @php
                    $w = $status->worker;
                @endphp
                <li wire:key="w-{{ $w?->id ?? 'built-in' }}" class="px-4 py-5 sm:px-6">
                    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                        <div class="min-w-0">
                            <h2 class="break-words text-base">{{ $status->name() }}</h2>
                            <x-ui.worker-status :state="$status->state()" :last-seen="$status->lastSeen()" class="mt-1.5" />
                        </div>
                        @if ($w)
                            <div class="flex shrink-0 flex-wrap gap-1 max-md:-ml-3">
                                <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $w->id }})" aria-label="Edit {{ $w->name }}">Edit</x-ui.button>
                                <x-ui.button variant="ghost" size="sm" wire:click="renewSecret({{ $w->id }})" wire:confirm="Create a new secret for {{ $w->name }}? The one the Worker has now keeps working until you remove it." aria-label="New secret for {{ $w->name }}">New secret</x-ui.button>
                                @if ($w->is_active)
                                    <x-ui.button variant="ghost" size="sm" wire:click="disable({{ $w->id }})" wire:confirm="Disable {{ $w->name }}? Its mail is no longer taken. Mail that still reaches the Worker waits in R2 for 7 days and then goes to failed/." aria-label="Disable {{ $w->name }}" class="text-bad">Disable</x-ui.button>
                                @else
                                    <x-ui.button variant="ghost" size="sm" wire:click="enable({{ $w->id }})" aria-label="Enable {{ $w->name }}">Enable</x-ui.button>
                                @endif
                            </div>
                        @endif
                    </div>

                    @if ($w)
                        <dl class="mt-4 grid gap-x-8 gap-y-3 text-sm sm:grid-cols-[2fr_1fr_1fr]">
                            <div class="min-w-0"><dt class="text-muted-foreground">Domains</dt><dd class="mt-0.5 break-all">{{ implode(', ', $w->domains) }}</dd></div>
                            <div class="min-w-0"><dt class="text-muted-foreground">Worker ID</dt><dd class="mt-0.5 break-all font-mono">{{ $w->public_id }}</dd></div>
                            <div><dt class="text-muted-foreground">Emails received</dt><dd class="mt-0.5 tabular-nums">{{ number_format($counts[$w->id] ?? 0) }}</dd></div>
                        </dl>
                        @if (! isset($w->secrets()['current']))
                            <p class="mt-4 ui-alert bg-bad-soft text-bad">The secret cannot be read, probably because <code class="font-mono">APP_KEY</code> changed. Create a new one and give it to the Worker.</p>
                        @elseif (isset($w->secrets()['previous']))
                            <div @class(['mt-4 ui-alert flex flex-wrap items-center justify-between gap-x-4 gap-y-2', 'bg-ok-soft text-ok' => $w->secret_used_at, 'bg-warn-soft text-warn' => ! $w->secret_used_at])>
                                <p>{{ $w->secret_used_at ? 'The new secret is in use. The old one still works until you remove it.' : 'The Worker does not use the new secret yet. The old one still works.' }}</p>
                                <x-ui.button variant="secondary" size="sm" wire:click="forgetPreviousSecret({{ $w->id }})" wire:confirm="{{ $w->secret_used_at ? 'Remove the old secret of '.$w->name.'?' : 'Remove the old secret of '.$w->name.' now? The Worker still uses it, so its mail waits in R2 until it has the new one.' }}">Remove old secret</x-ui.button>
                            </div>
                        @endif
                    @elseif ($status->state() === 'off')
                        <p class="mt-3 text-sm text-muted-foreground">For a single Cloudflare account, with <code class="font-mono">MAILROUTE_INBOUND_SECRET</code> on the server. Or add a Worker here.</p>
                    @else
                        <p class="mt-3 text-sm text-muted-foreground">Uses <code class="font-mono">MAILROUTE_INBOUND_SECRET</code> from the server and sends no Worker ID. It may deliver to every mailbox here. To turn it off, empty that value.</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-ui.card>

    <p class="mt-4 text-sm text-muted-foreground">The steps for a Worker in another account are in <code class="font-mono">workers/inbound/README.md</code>. What waits in R2 is on @can('manage_mailboxes')<a href="{{ route('inbox-health') }}" wire:navigate class="link-underline">Inbox health</a>@else Inbox health @endcan.</p>

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit Worker' : 'Add Worker'" close="$set('showForm', false)">
            <form id="worker-form" wire:submit="save" class="space-y-4">
                <div>
                    <label for="w-name" class="ui-label">Name</label>
                    <input id="w-name" wire:model="name" @invalid('name', 'w-name-help') class="ui-field" autocomplete="off" maxlength="80" placeholder="e.g. Campus account" autofocus>
                    <p id="w-name-help" class="mt-1.5 text-sm text-muted-foreground">Used in alerts and on Inbox health.</p>
                    <x-ui.error for="name" />
                </div>
                <div>
                    <label for="w-domains" class="ui-label">Domains</label>
                    <textarea id="w-domains" wire:model="domains" @invalid('domains', 'w-domains-help') rows="4" class="ui-field" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="example.com"></textarea>
                    <p id="w-domains-help" class="mt-1.5 text-sm text-muted-foreground">One per line, exactly as after the @ in the mailbox address. A subdomain is a domain of its own. The Worker refuses mail for domains that are not listed.</p>
                    <x-ui.error for="domains" />
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="worker-form">{{ $editingId ? 'Save changes' : 'Add Worker' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    @if ($issued)
        <x-ui.modal :title="$issued['renewed'] ? 'New secret for '.$issued['name'] : 'Connect '.$issued['name']" close="closeIssued">
            <p class="text-muted-foreground">This is the only time the secret is shown. Paste it when <code class="font-mono">npx wrangler secret put INBOUND_SECRET</code> asks for it.</p>
            <dl class="mt-4 space-y-4">
                @foreach (['INBOUND_SECRET' => $issued['secret'], 'WORKER_ID' => $issued['id']] as $label => $value)
                    <div>
                        <dt class="ui-label">{{ $label }}</dt>
                        <dd class="flex items-center gap-2 rounded-md bg-muted p-2 pl-3">
                            <code class="min-w-0 flex-1 break-all font-mono text-sm">{{ $value }}</code>
                            <x-ui.copy js="{{ Js::from($value) }}" aria-label="Copy {{ $label }}" />
                        </dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-4 text-sm text-muted-foreground">
                @if ($issued['renewed'])
                    The Worker ID stays the same. The old secret keeps working until you remove it.
                @else
                    <code class="font-mono">WORKER_ID</code> goes under <code class="font-mono">[vars]</code> in <code class="font-mono">wrangler.toml</code>. The Worker shows as connected here within 5 minutes after both are deployed.
                @endif
            </p>
            <x-slot:footer>
                <x-ui.button wire:click="closeIssued">Done</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
