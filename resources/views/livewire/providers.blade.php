<div>
    <x-ui.page-header title="Upstream mail servers"
        description="Every SMTP server or email API the router can send through. Credentials are encrypted at rest.">
        <x-slot:actions>
            <x-ui.button wire:click="create">Add provider</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <p class="mb-3 text-sm text-muted-foreground">Hourly limits reset on the hour and daily limits at 00:00 UTC (07:00 WIB). "Sent 24h" is a rolling 24 hours, so it can be higher than the daily count.</p>

    <x-ui.card :padding="false">
        @forelse ($providers as $p)
            <div wire:key="provider-{{ $p->id }}" class="flex flex-col gap-4 border-t border-border px-5 py-4 first:border-t-0 sm:px-6 xl:flex-row xl:items-center">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <x-ui.provider-icon :type="$p->type" class="size-9 text-sm" />
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="truncate text-base">{{ $p->name }}</p>
                            <x-ui.status :status="$p->is_active ? $p->health : 'paused'" />
                        </div>
                        <p class="mt-0.5 truncate text-sm text-muted-foreground">
                            {{ $p->typeLabel() }}
                            @if ($p->type === 'smtp') · {{ $p->config['host'] ?? '' }}:{{ $p->config['port'] ?? '' }} @endif
                            @if ($p->type === 'mailgun') · {{ $p->config['domain'] ?? '' }} @endif
                            · priority {{ $p->priority }} · weight {{ $p->weight }}
                            @if ($p->from_address) · from {{ $p->from_address }} @endif
                        </p>
                        @if ($p->health !== 'healthy' && $p->last_error)
                            <p class="mt-1 line-clamp-1 text-sm text-bad" title="{{ $p->last_error }}">{{ $p->last_error }}</p>
                        @endif
                        @if ($p->isCoolingDown())
                            <p class="mt-0.5 text-sm text-warn">Skipped until {{ $p->cooldown_until->diffForHumans() }}</p>
                        @endif
                    </div>
                </div>

                @php $cells = count($usage[$p->id]) + 1; @endphp
                <div class="grid w-full max-w-md grid-cols-2 gap-x-5 gap-y-3 sm:grid-cols-[repeat(var(--cols),minmax(0,1fr))] xl:w-[22rem] xl:shrink-0 xl:grid-cols-4" style="--cols: {{ max(2, $cells) }}">
                    <div class="min-w-0 text-sm" title="Emails sent in the last 24 hours (rolling). Not the same as the per-day limit, which counts the current UTC day.">
                        <p class="truncate text-muted-foreground">Sent 24h</p>
                        <p class="tabular-nums">{{ number_format($p->sent_24h) }}</p>
                    </div>
                    @forelse ($usage[$p->id] as $window => $u)
                        <div @class(['min-w-0 text-sm', 'xl:col-start-2' => $window === 'minute', 'xl:col-start-3' => $window === 'hour', 'xl:col-start-4' => $window === 'day']) title="{{ $window === 'minute' ? 'Resets every minute' : ($window === 'hour' ? 'Resets on the hour (UTC)' : 'Resets at 00:00 UTC') }}">
                            <p class="truncate text-muted-foreground">Per {{ $window }}</p>
                            <p class="tabular-nums">{{ $u['used'] }}<span class="text-muted-foreground">/{{ $u['limit'] }}</span></p>
                            <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-muted">
                                <div @class(['h-full rounded-full', 'bg-bad' => $u['used'] >= $u['limit'], 'bg-primary' => $u['used'] < $u['limit']]) style="width: {{ min(100, $u['used'] / $u['limit'] * 100) }}%"></div>
                            </div>
                        </div>
                    @empty
                        <div class="min-w-0 text-sm xl:col-start-2">
                            <p class="truncate text-muted-foreground">Limits</p>
                            <p class="text-muted-foreground">None</p>
                        </div>
                    @endforelse
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
                    <x-ui.button variant="secondary" size="sm" wire:click="testConnection({{ $p->id }})" wire:loading.attr="disabled" wire:target="testConnection({{ $p->id }})">
                        <span wire:loading.remove wire:target="testConnection({{ $p->id }})">Test</span>
                        <span wire:loading wire:target="testConnection({{ $p->id }})">Testing…</span>
                    </x-ui.button>
                    <x-ui.button variant="secondary" size="sm" wire:click="openTest({{ $p->id }})">Send test</x-ui.button>
                    <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $p->id }})">Edit</x-ui.button>
                    <div x-data="{ open: false }" class="relative">
                        <x-ui.button variant="ghost" size="sm" x-on:click="open = !open" x-bind:aria-expanded="open" aria-label="More actions">
                            <svg class="size-4" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/></svg>
                        </x-ui.button>
                        <div x-show="open" x-cloak x-on:click.outside="open = false" x-on:keydown.escape.window="open = false"
                             x-transition:enter="transition-[opacity,scale] duration-150" x-transition:enter-start="opacity-0 motion-safe:scale-[.97]"
                             x-transition:leave="transition-[opacity,scale] duration-[120ms]" x-transition:leave-end="opacity-0 motion-safe:scale-[.97]"
                             class="ui-menu absolute right-0 z-10 mt-1 w-44 origin-top-right">
                            <button type="button" wire:click="toggle({{ $p->id }})" x-on:click="open = false"><x-ui.icon :name="$p->is_active ? 'pause' : 'play'" /> {{ $p->is_active ? 'Pause' : 'Resume' }}</button>
                            <button type="button" wire:click="resetHealth({{ $p->id }})" x-on:click="open = false"><x-ui.icon name="refresh" /> Reset health</button>
                            <button type="button" wire:click="delete({{ $p->id }})" wire:confirm="Delete {{ $p->name }}? Routes that use it will skip it." class="text-bad"><x-ui.icon name="trash" class="text-bad!" /> Delete</button>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <x-ui.empty title="No providers yet" description="Add an SMTP server, Resend, SendGrid or Mailgun account. Without a routing rule, every active provider is used in priority order.">
                <x-ui.button wire:click="create">Add provider</x-ui.button>
            </x-ui.empty>
        @endforelse
    </x-ui.card>

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit provider' : 'Add provider'" close="$set('showForm', false)" wide>
            <form id="provider-form" wire:submit="save" class="space-y-5">
                <div>
                    <span class="ui-label">Type</span>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach (\App\Models\Provider::TYPES as $value => $label)
                            <label @class([
                                'ui-choice items-center gap-2 px-3 py-2.5',
                                'pointer-events-none opacity-50' => $editingId && $form['type'] !== $value,
                            ])>
                                <input type="radio" wire:model.live="form.type" value="{{ $value }}" class="sr-only" @disabled($editingId)>
                                <x-ui.provider-icon :type="$value" class="size-6 text-xs" /> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label for="p-name" class="ui-label">Name</label>
                    <input id="p-name" wire:model="form.name" @invalid('form.name') class="ui-field" placeholder="e.g. Office SMTP, Resend main" required>
                    <x-ui.error for="form.name" />
                </div>

                <div>
                    <label for="p-from" class="ui-label">Default sender (From)</label>
                    <input id="p-from" wire:model="form.from_address" @invalid('form.from_address') class="ui-field" placeholder="Acme <noreply@your-verified-domain.com>" autocomplete="off">
                    <p class="mt-1.5 text-sm text-muted-foreground">Mail sent through this provider uses this From, and the original sender becomes the Reply-To. Use an address on a domain verified with this provider. Leave blank to send with each email's own From. Inbox replies keep their mailbox address and skip this provider when it is on another domain.</p>
                    <x-ui.error for="form.from_address" />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach ($fields as $f)
                        <div wire:key="field-{{ $form['type'] }}-{{ $f['key'] }}" @class(['sm:col-span-2' => in_array($f['key'], ['api_key', 'host'])])>
                            <label for="cfg-{{ $f['key'] }}" class="ui-label">{{ $f['label'] }}</label>
                            @if ($f['type'] === 'select')
                                <select id="cfg-{{ $f['key'] }}" wire:model="config.{{ $f['key'] }}" @invalid('config.'.$f['key']) class="ui-field">
                                    @foreach ($f['options'] as $v => $l)
                                        <option value="{{ $v }}">{{ $l }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input id="cfg-{{ $f['key'] }}" wire:model="config.{{ $f['key'] }}" @invalid('config.'.$f['key']) type="{{ $f['type'] }}" class="ui-field"
                                       placeholder="{{ ! empty($f['secret']) && $editingId ? 'Leave blank to keep current (re-enter it if you change the connection details)' : ($f['hint'] ?? '') }}"
                                       autocomplete="off">
                            @endif
                            <x-ui.error :for="'config.'.$f['key']" />
                        </div>
                    @endforeach
                </div>

                <div class="ui-well">
                    <p class="text-sm">Routing</p>
                    <p class="mt-0.5 text-sm text-muted-foreground">Used when no routing rule applies. Lower priority is tried first.</p>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <div>
                            <label for="p-priority" class="ui-label">Priority</label>
                            <input id="p-priority" type="number" min="0" wire:model="form.priority" class="ui-field">
                        </div>
                        <div>
                            <label for="p-weight" class="ui-label">Weight</label>
                            <input id="p-weight" type="number" min="0" wire:model="form.weight" class="ui-field">
                        </div>
                    </div>
                    <p class="mt-4 text-sm">Rate limits</p>
                    <p class="mt-0.5 text-sm text-muted-foreground">When a limit is reached, mail moves to the next provider. Leave blank for no limit.</p>
                    <div class="mt-3 grid grid-cols-3 gap-3">
                        @foreach (['minute', 'hour', 'day'] as $w)
                            <div>
                                <label for="p-limit-{{ $w }}" class="ui-label">Per {{ $w }}</label>
                                <input id="p-limit-{{ $w }}" type="number" min="1" wire:model="form.limit_per_{{ $w }}" @invalid('form.limit_per_'.$w) class="ui-field" placeholder="∞">
                                <x-ui.error :for="'form.limit_per_'.$w" />
                            </div>
                        @endforeach
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="form.is_active" class="ui-check"> Active
                </label>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="provider-form">{{ $editingId ? 'Save changes' : 'Add provider' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    @if ($testingId)
        <x-ui.modal title="Send a test email" close="$set('testingId', null)">
            <form id="test-form" wire:submit="sendTest" class="space-y-4">
                <p class="text-sm text-muted-foreground">Sends directly through this provider, bypassing routing.</p>
                <div>
                    <label for="t-from" class="ui-label">From</label>
                    <input id="t-from" wire:model="testFrom" @invalid('testFrom') class="ui-field" placeholder="Acme <hello@acme.com>">
                    <x-ui.error for="testFrom" />
                </div>
                <div>
                    <label for="t-to" class="ui-label">To</label>
                    <input id="t-to" wire:model="testTo" @invalid('testTo') type="email" class="ui-field" placeholder="you@example.com">
                    <x-ui.error for="testTo" class="mt-1.5 break-words text-sm" />
                </div>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('testingId', null)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="test-form" wire:loading.attr="disabled" wire:target="sendTest">
                    <span wire:loading.remove wire:target="sendTest">Send</span>
                    <span wire:loading wire:target="sendTest">Sending…</span>
                </x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
