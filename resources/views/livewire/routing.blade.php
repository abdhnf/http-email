<div>
    <x-ui.page-header title="Decide where each email goes"
        description="Rules are checked top to bottom. The first rule whose conditions all match picks the providers; otherwise the default route is used.">
        <x-slot:actions>
            <x-ui.button wire:click="create">New route</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_340px]">
        <x-ui.card :padding="false">
            @forelse ($rules as $i => $rule)
                <div wire:key="rule-{{ $rule->id }}" class="flex flex-wrap gap-3 border-t border-border px-4 py-4 first:border-t-0 sm:flex-nowrap sm:px-5">
                    <div class="flex flex-col items-center gap-0.5 pt-0.5">
                        <button type="button" wire:click="move({{ $rule->id }}, -1)" @disabled($i === 0) class="ui-icon-btn" aria-label="Move up">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6"/></svg>
                        </button>
                        <span class="text-xs tabular-nums text-muted-foreground">{{ $i + 1 }}</span>
                        <button type="button" wire:click="move({{ $rule->id }}, 1)" @disabled($loop->last) class="ui-icon-btn" aria-label="Move down">
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-base">{{ $rule->name }}</p>
                            @if ($rule->is_default)<x-ui.badge tone="info">Default</x-ui.badge>@endif
                            @unless ($rule->is_active)<x-ui.badge>Paused</x-ui.badge>@endunless
                        </div>
                        <p class="mt-0.5 text-sm text-muted-foreground">
                            <span class="font-mono text-sm">{{ $rule->conditionSummary() }}</span>
                            · {{ \App\Models\RoutingRule::STRATEGIES[$rule->strategy] }}
                        </p>
                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                            @forelse ($rule->providers as $p)
                                <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full bg-secondary py-0.5 pl-0.5 pr-2.5 shadow-button text-sm">
                                    <x-ui.provider-icon :type="$p->type" class="size-5 rounded-full text-xs" />
                                    {{ $p->name }}
                                    <span class="text-muted-foreground">{{ $rule->strategy === 'weighted' ? $p->pivot->weight.'w' : '#'.$p->pivot->priority }}</span>
                                </span>
                                @if (! $loop->last && $rule->strategy === 'failover')
                                    <svg class="size-3 text-muted-foreground" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 6 6 6-6 6"/></svg>
                                @endif
                            @empty
                                <span class="text-sm text-bad">No providers</span>
                            @endforelse
                        </div>
                    </div>

                    <div class="flex w-full shrink-0 items-start gap-1 pl-7 sm:w-auto sm:pl-0">
                        <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $rule->id }})">Edit</x-ui.button>
                        <x-ui.button variant="ghost" size="sm" wire:click="toggle({{ $rule->id }})">{{ $rule->is_active ? 'Pause' : 'Resume' }}</x-ui.button>
                        <x-ui.button variant="ghost" size="sm" wire:click="delete({{ $rule->id }})" wire:confirm="Delete route {{ $rule->name }}?" class="text-bad">Delete</x-ui.button>
                    </div>
                </div>
            @empty
                <x-ui.empty title="No routes yet" description="Without routes every active provider is used in priority order. Add a default route to control failover and weights, then add rules for specific domains or tags.">
                    <x-ui.button wire:click="create">Create the default route</x-ui.button>
                </x-ui.empty>
            @endforelse
        </x-ui.card>

        {{-- Simulator --}}
        <x-ui.card class="h-fit">
            <h2 class="text-base">Try a route</h2>
            <p class="mt-1 text-sm text-muted-foreground">See which route and providers an email would use. Nothing is sent.</p>
            <form wire:submit="simulate" class="mt-4 space-y-3">
                <div>
                    <label for="sim-from" class="ui-label">From</label>
                    <input id="sim-from" wire:model="sim.from" @invalid('sim.from') class="ui-field" placeholder="news@acme.com">
                    <x-ui.error for="sim.from" class="mt-1 text-sm" />
                </div>
                <div>
                    <label for="sim-to" class="ui-label">To</label>
                    <input id="sim-to" wire:model="sim.to" @invalid('sim.to') class="ui-field" placeholder="someone@gmail.com">
                    <x-ui.error for="sim.to" class="mt-1 text-sm" />
                </div>
                <div>
                    <label for="sim-tag" class="ui-label">Tag <span class="text-muted-foreground">(optional)</span></label>
                    <input id="sim-tag" wire:model="sim.tag" class="ui-field" placeholder="category:promo">
                </div>
                @if ($apiKeys->isNotEmpty())
                    <div>
                        <label for="sim-key" class="ui-label">API key <span class="text-muted-foreground">(optional)</span></label>
                        <select id="sim-key" wire:model="sim.api_key_id" class="ui-field">
                            <option value="">Any</option>
                            @foreach ($apiKeys as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <x-ui.button type="submit" variant="secondary" class="w-full">Simulate</x-ui.button>
            </form>

            @if ($simResult)
                <div class="ui-well mt-4">
                    <p class="text-xs text-muted-foreground">Route</p>
                    <p class="mt-1">{{ $simResult['rule'] ?? 'No route (fallback)' }}</p>
                    <p class="text-sm text-muted-foreground">{{ $simResult['strategy'] }}</p>
                    <p class="mt-3 text-xs text-muted-foreground">Try order</p>
                    @if ($simResult['providers'])
                        <ol class="mt-1 list-inside list-decimal space-y-0.5">
                            @foreach ($simResult['providers'] as $name)<li>{{ $name }}</li>@endforeach
                        </ol>
                    @else
                        <p class="mt-1 text-bad">No available provider</p>
                    @endif
                </div>
            @endif
        </x-ui.card>
    </div>

    @if ($showForm)
        <x-ui.modal :title="$editingId ? 'Edit route' : 'New route'" close="$set('showForm', false)" wide>
            <form id="route-form" wire:submit="save" class="space-y-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="r-name" class="ui-label">Name</label>
                        <input id="r-name" wire:model="form.name" @invalid('form.name') class="ui-field" placeholder="e.g. Gmail recipients">
                        <x-ui.error for="form.name" />
                    </div>
                    <div>
                        <label for="r-strategy" class="ui-label">Strategy</label>
                        <select id="r-strategy" wire:model.live="form.strategy" class="ui-field">
                            @foreach (\App\Models\RoutingRule::STRATEGIES as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                        </select>
                    </div>
                </div>

                <label class="ui-choice items-start gap-2.5 p-3">
                    <input type="checkbox" wire:model.live="form.is_default" class="mt-0.5 ui-check">
                    <span><span>Default route</span><br><span class="text-sm text-muted-foreground">Used for any email no other rule matches. Only one route can be the default.</span></span>
                </label>

                @unless ($form['is_default'])
                    <div>
                        <p class="ui-label">Conditions <span class="text-muted-foreground">(all must match)</span></p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label for="c-from" class="mb-1 block text-sm text-muted-foreground">From domain</label>
                                <input id="c-from" wire:model="form.conditions.from_domain" class="ui-field" placeholder="acme.com, *.acme.com">
                            </div>
                            <div>
                                <label for="c-to" class="mb-1 block text-sm text-muted-foreground">Recipient domain</label>
                                <input id="c-to" wire:model="form.conditions.to_domain" class="ui-field" placeholder="gmail.com, yahoo.com">
                            </div>
                            <div>
                                <label for="c-tag" class="mb-1 block text-sm text-muted-foreground">Tag</label>
                                <input id="c-tag" wire:model="form.conditions.tag" class="ui-field" placeholder="category or category:promo">
                            </div>
                            <div>
                                <label for="c-key" class="mb-1 block text-sm text-muted-foreground">API key</label>
                                <select id="c-key" wire:model="form.conditions.api_key_id" class="ui-field">
                                    <option value="">Any key</option>
                                    @foreach ($apiKeys as $k)<option value="{{ $k->id }}">{{ $k->name }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <x-ui.error for="form.conditions" />
                    </div>
                @endunless

                <div>
                    <p class="ui-label">Providers</p>
                    <p class="-mt-1 mb-2 text-sm text-muted-foreground">
                        {{ $form['strategy'] === 'weighted'
                            ? 'Traffic is split by weight; if the picked provider fails, the others are tried by priority.'
                            : 'Tried in priority order (lowest first); the next one takes over when one fails or hits its limit.' }}
                    </p>
                    <div class="overflow-hidden rounded-lg border border-border">
                        <div class="grid grid-cols-[minmax(0,1fr)_80px_80px] gap-3 bg-muted px-3 py-2 text-xs text-muted-foreground">
                            <span>Provider</span><span>Priority</span><span>Weight</span>
                        </div>
                        @forelse ($providers as $id => $p)
                            <div wire:key="m-{{ $id }}" class="grid grid-cols-[minmax(0,1fr)_80px_80px] items-center gap-3 border-t border-border px-3 py-2">
                                <label class="flex min-w-0 items-center gap-2 text-sm">
                                    <input type="checkbox" wire:model.live="members.{{ $id }}.enabled" class="ui-check">
                                    <x-ui.provider-icon :type="$p->type" class="size-5 text-xs" />
                                    <span class="truncate">{{ $p->name }}</span>
                                </label>
                                <input type="number" min="0" wire:model="members.{{ $id }}.priority" class="ui-field px-2 py-1.5" aria-label="Priority for {{ $p->name }}" @disabled(empty($members[$id]['enabled']))>
                                <input type="number" min="0" wire:model="members.{{ $id }}.weight" class="ui-field px-2 py-1.5" aria-label="Weight for {{ $p->name }}" @disabled(empty($members[$id]['enabled']))>
                            </div>
                        @empty
                            <p class="border-t border-border px-3 py-4 text-sm text-muted-foreground">Add a provider first.</p>
                        @endforelse
                    </div>
                    <x-ui.error for="members" />
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="form.is_active" class="ui-check"> Active
                </label>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" wire:click="$set('showForm', false)">Cancel</x-ui.button>
                <x-ui.button type="submit" form="route-form">Save route</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
