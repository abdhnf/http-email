<div>
    <x-ui.page-header title="Keys for your applications"
        description="Send as a Bearer token. A key reads only the emails it sent, unless you allow it to read all of them.">
        <x-slot:actions>
            <x-ui.button wire:click="create">Create key</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false" class="relative overflow-x-auto">
        @if ($keys->isEmpty())
            <x-ui.empty title="No API keys yet" description="Create a key, then point your Resend SDK or HTTP client at this server.">
                <x-ui.button wire:click="create">Create key</x-ui.button>
            </x-ui.empty>
        @else
            {{-- Phones: one card per key --}}
            <ul class="divide-y divide-border md:hidden">
                @foreach ($keys as $k)
                    <li wire:key="mk-{{ $k->id }}" class="px-4 py-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm">{{ $k->name }}</p>
                                <p class="mt-0.5 font-mono text-sm text-muted-foreground">{{ $k->prefix }}…</p>
                            </div>
                            @if ($k->revoked_at)
                                <x-ui.badge tone="bad">Revoked</x-ui.badge>
                            @else
                                <span class="flex shrink-0 flex-col items-end gap-1">
                                    <x-ui.badge :tone="$k->permission === 'full_access' ? 'info' : 'neutral'">{{ \App\Models\ApiKey::PERMISSIONS[$k->permission] }}</x-ui.badge>
                                    @if ($k->reads_all_emails)<x-ui.badge tone="warn">Reads all emails</x-ui.badge>@endif
                                </span>
                            @endif
                        </div>
                        <div class="mt-2 flex items-center justify-between gap-3 text-sm text-muted-foreground">
                            <span>{{ number_format($k->emails_count) }} emails · used {{ $k->last_used_at?->diffForHumans(short: true) ?? 'never' }}</span>
                            @unless ($k->revoked_at)
                                <x-ui.button variant="ghost" size="sm" wire:click="revoke({{ $k->id }})" wire:confirm="Revoke {{ $k->name }}? Apps using it will get 403 immediately." class="text-bad">Revoke</x-ui.button>
                            @endunless
                        </div>
                    </li>
                @endforeach
            </ul>

            <table class="ui-table min-w-[640px] max-md:hidden">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Token</th>
                        <th>Permission</th>
                        <th class="text-right">Emails</th>
                        <th>Last used</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($keys as $k)
                        <tr wire:key="key-{{ $k->id }}">
                            <td>{{ $k->name }}</td>
                            <td class="font-mono text-sm text-muted-foreground">{{ $k->prefix }}…</td>
                            <td>
                                @if ($k->revoked_at)
                                    <x-ui.badge tone="bad">Revoked</x-ui.badge>
                                @else
                                    <x-ui.badge :tone="$k->permission === 'full_access' ? 'info' : 'neutral'">{{ \App\Models\ApiKey::PERMISSIONS[$k->permission] }}</x-ui.badge>
                                    @if ($k->reads_all_emails)<x-ui.badge tone="warn">Reads all emails</x-ui.badge>@endif
                                @endif
                            </td>
                            <td class="text-right tabular-nums">{{ number_format($k->emails_count) }}</td>
                            <td class="text-muted-foreground">{{ $k->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                            <td class="text-right">
                                @unless ($k->revoked_at)
                                    <x-ui.button variant="ghost" size="sm" wire:click="revoke({{ $k->id }})" wire:confirm="Revoke {{ $k->name }}? Apps using it will get 403 immediately." class="text-bad">Revoke</x-ui.button>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-ui.card>

    @if ($showForm)
        <x-ui.modal :title="$newToken ? 'Copy your key' : 'Create API key'" close="close">
            @if ($newToken)
                <p class="text-muted-foreground">This is the only time the key is shown. Store it somewhere safe.</p>
                <div class="mt-4 flex items-center gap-2 rounded-md bg-muted p-2 pl-3">
                    <code class="min-w-0 flex-1 break-all font-mono">{{ $newToken }}</code>
                    <x-ui.copy js="{{ Js::from($newToken) }}" />
                </div>
            @else
                <form id="key-form" wire:submit="save" class="space-y-4">
                    <div>
                        <label for="k-name" class="ui-label">Name</label>
                        <input id="k-name" wire:model="name" @invalid('name') class="ui-field" placeholder="e.g. Production app" autofocus>
                        <x-ui.error for="name" />
                    </div>
                    <div>
                        <span class="ui-label">Permission</span>
                        <div class="space-y-2">
                            @foreach ($grantable as $value => $label)
                                <label class="ui-choice items-start gap-2.5 p-3">
                                    <input type="radio" wire:model.live="permission" value="{{ $value }}" class="mt-0.5 ui-check">
                                    <span><span>{{ $label }}</span><br><span class="text-sm text-muted-foreground">{{ \App\Models\ApiKey::DESCRIPTIONS[$value] }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @unless (isset($grantable['full_access']))
                            <p class="mt-2 text-sm text-muted-foreground">Full access needs a role that can manage contacts, templates and broadcasts.</p>
                        @endunless
                    </div>
                    @if ($permission !== 'sending_access')
                        <div>
                            <span class="ui-label">Emails it can read</span>
                            @can('view_email_content')
                                <label class="ui-choice items-start gap-2.5 p-3">
                                    <input type="checkbox" wire:model="readsAllEmails" @invalid('readsAllEmails') class="mt-0.5 ui-check">
                                    <span>Read all emails<br><span class="text-sm text-muted-foreground">Also those sent with other keys, from the dashboard and by broadcasts, with their content. Leave it off for an app that only follows its own emails. Inbox replies are never included.</span></span>
                                </label>
                            @else
                                <p class="text-sm text-muted-foreground">Only the emails sent with this key. Reading all emails needs a role that can read email content.</p>
                            @endcan
                            <x-ui.error for="readsAllEmails" />
                        </div>
                    @endif
                </form>
            @endif
            <x-slot:footer>
                @if ($newToken)
                    <x-ui.button wire:click="close">Done</x-ui.button>
                @else
                    <x-ui.button variant="secondary" wire:click="close">Cancel</x-ui.button>
                    <x-ui.button type="submit" form="key-form">Create key</x-ui.button>
                @endif
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
