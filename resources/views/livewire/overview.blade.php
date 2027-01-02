<div wire:poll.30s.visible>
    @php
        $hour = \App\Support\Clock::now()->hour;
        $greeting = $hour < 11 ? 'Good morning' : ($hour < 15 ? 'Good afternoon' : ($hour < 19 ? 'Good evening' : 'Good night'));
        $statusMeta = [
            'sent' => ['Delivered', 'var(--chart-1)'],
            'failed' => ['Failed', 'var(--bad)'],
            'queued' => ['Queued', 'var(--warn)'],
            'sending' => ['Sending', 'var(--chart-5)'],
            'scheduled' => ['Scheduled', 'var(--muted-foreground)'],
            'canceled' => ['Canceled', 'var(--chart-other)'],
        ];
    @endphp

    <x-ui.page-header :title="$greeting.', '.strtok(auth()->user()->name, ' ')" :description="$range === 1 ? 'Mail traffic today.' : 'Mail traffic for the last '.$ranges[$range].'.'">
        <x-slot:actions>
            <x-ui.segmented ground role="group" aria-label="Time range">
                @foreach ($ranges as $value => $label)
                    <button type="button" wire:click="$set('range', {{ $value }})" @class(['is-active' => $range === $value]) aria-pressed="{{ $range === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </x-ui.segmented>
            @can('send_emails')
                <x-ui.button :href="route('compose')"><x-ui.icon name="send" /> Send email</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Headline --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[1.25fr_1fr]">
        <x-ui.card class="flex flex-col">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-muted-foreground">Delivered</h2>
                    <p class="mt-2 text-5xl leading-none tracking-[-0.03em] tabular-nums">{{ number_format($sent) }}</p>
                </div>
                @if ($trend !== null)
                    <x-ui.badge class="whitespace-normal">{{ $trend >= 0 ? '▲' : '▼' }} {{ abs($trend) }}% vs {{ $range === 1 ? 'yesterday so far' : 'previous '.$ranges[$range] }}</x-ui.badge>
                @endif
            </div>
            {{-- Sparkline of delivered per day --}}
            @php
                $maxSent = max(1, $days->max('sent'));
                $count = $days->count();
                $points = $days->values()->map(fn ($d, $i) => round($count > 1 ? $i / ($count - 1) * 100 : 50, 2).','.round(38 - $d['sent'] / $maxSent * 34, 2))->implode(' ');
            @endphp
            <svg viewBox="0 0 100 40" preserveAspectRatio="none" class="mt-auto h-20 w-full pt-4" aria-hidden="true">
                <polyline points="{{ $points }}" fill="none" stroke="var(--foreground)" stroke-width="1.5" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round" />
            </svg>
        </x-ui.card>

        <div class="grid grid-cols-2 gap-4">
            @foreach ([
                ['Success rate', $successRate, 1, '%', 'check'],
                ['Failed', $failed, 0, '', 'alert'],
                ['In queue now', $pending, 0, '', 'clock'],
                ['Avg. delivery', $avgSeconds, 1, 's', 'send'],
            ] as [$label, $value, $decimals, $suffix, $icon])
                <x-ui.card class="max-sm:p-4">
                    <div class="flex items-center justify-between gap-2 text-muted-foreground">
                        <h2>{{ $label }}</h2>
                        <x-ui.icon :name="$icon" />
                    </div>
                    <p class="mt-3 text-2xl tabular-nums tracking-[-0.01em]">{{ $value === null ? 'n/a' : number_format((float) $value, $decimals).$suffix }}</p>
                </x-ui.card>
            @endforeach
        </div>
    </div>

    {{-- Receiving: totals only, the mailboxes are on Inbox health --}}
    <x-ui.card class="mt-4 flex flex-wrap items-center gap-x-10 gap-y-3">
        <h2 class="text-base">Receiving</h2>
        <dl class="flex flex-wrap items-baseline gap-x-10 gap-y-2">
            <div class="flex items-baseline gap-2"><dt class="order-2 text-muted-foreground">received {{ $range === 1 ? 'today' : 'in '.$ranges[$range] }}</dt><dd class="text-2xl tabular-nums tracking-[-0.01em]">{{ number_format($receiving['received']) }}</dd></div>
            <div class="flex items-baseline gap-2"><dt class="order-2 text-muted-foreground">unread</dt><dd class="text-2xl tabular-nums tracking-[-0.01em]">{{ number_format($receiving['unread']) }}</dd></div>
        </dl>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 xl:ml-auto">
            <x-ui.worker-status :state="$receiving['worker']" :last-seen="$receiving['workers'] > 1 && $receiving['worker'] === 'connected' ? null : $receiving['lastSeen']" />
            @if ($receiving['workers'] > 1)
                <span class="text-sm text-muted-foreground">{{ $receiving['inState'] === $receiving['workers'] ? "all {$receiving['workers']} Workers" : "{$receiving['inState']} of {$receiving['workers']} Workers" }}</span>
            @endif
        </div>
        @can('manage_mailboxes')<a href="{{ route('inbox-health') }}" wire:navigate class="inline-flex items-center text-sm link-underline pointer-coarse:-my-3 pointer-coarse:min-h-11">Inbox health</a>@endcan
    </x-ui.card>

    {{-- Volume chart + status donut --}}
    <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-[1fr_340px]">
        <x-ui.card wire:key="chart-{{ $range }}">
            @php
                $legend = collect($colors)->map(fn ($c, $id) => ['id' => $id, 'name' => $c === 'var(--chart-other)' ? 'Other providers' : ($names[$id] ?? 'Provider'), 'color' => $c])
                    ->filter(fn ($l) => $days->contains(fn ($d) => isset($d['by'][$l['id']])))
                    ->unique('color')->values();
                $unit = $hourly ? 'hour' : 'day';
            @endphp
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 class="text-base">Volume per {{ $hourly ? 'hour' : 'day' }}</h2>
                    <p class="text-sm text-muted-foreground">{{ number_format($total) }} emails accepted {{ $range === 1 ? 'today' : 'in this period' }}</p>
                    @if ($capacity > 0 && ! $quotaOnAxis)
                        <p class="text-sm text-muted-foreground">Quota {{ number_format($capacity) }}/{{ $hourly ? 'h' : 'day' }}{{ $unlimited ? ' + '.$unlimited.' unlimited' : '' }}, far above the scale of this chart.</p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                    @foreach ($legend as $l)
                        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: {{ $l['color'] }}"></span>{{ $l['name'] }}</span>
                    @endforeach
                    <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-bad"></span>Failed</span>
                    @if ($quotaOnAxis)
                        <span class="flex items-center gap-1.5"><span class="w-4 border-t-2 border-dashed border-warn"></span>Quota per {{ $unit }}</span>
                    @endif
                </div>
            </div>

            @if ($nearLimit->isNotEmpty())
                <div class="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 ui-alert bg-warn-soft text-warn" role="status">
                    <x-ui.icon name="alert" class="size-4 shrink-0 text-warn" />
                    <p class="min-w-0 flex-1">
                        <span>{{ $nearLimit->count() }} {{ str('provider')->plural($nearLimit->count()) }} {{ $nearLimit->contains(fn ($q) => $q['full']) ? 'at or near' : 'near' }} the sending quota.</span>
                        Add another provider before mail starts waiting for capacity.
                    </p>
                    @can('manage_providers')<a href="{{ route('providers') }}" wire:navigate class="shrink-0 link-underline">Add provider</a>@endcan
                </div>
            @endif

            <div class="mt-6 flex gap-3">
                {{-- Y axis --}}
                <div class="relative h-[232px] w-9 shrink-0 text-right text-xs tabular-nums text-muted-foreground" aria-hidden="true">
                    @for ($v = 4; $v >= 0; $v--)
                        <span class="absolute right-0 -translate-y-1/2 leading-none" style="top: {{ (4 - $v) * 25 }}%">{{ number_format($axis['step'] * $v) }}</span>
                    @endfor
                </div>
                <div class="relative min-w-0 flex-1">
                    {{-- Gridlines --}}
                    <div class="pointer-events-none absolute inset-x-0 top-0 flex h-[232px] flex-col justify-between">
                        @for ($v = 0; $v < 5; $v++)<div class="border-t border-dashed border-border"></div>@endfor
                    </div>
                    {{-- Quota line --}}
                    @if ($quotaOnAxis)
                        <div class="pointer-events-none absolute inset-x-0 top-0 z-[1] h-[232px]" aria-hidden="true">
                            <div class="absolute inset-x-0 border-t-2 border-dashed border-warn" style="top: {{ 100 - $capacity / $axis['top'] * 100 }}%">
                                <span class="absolute right-0 -translate-y-full rounded-md bg-card px-1.5 py-0.5 text-xs text-warn">
                                    Quota {{ number_format($capacity) }}/{{ $hourly ? 'h' : 'day' }}@if ($unlimited) + {{ $unlimited }} unlimited @endif
                                </span>
                            </div>
                        </div>
                    @endif
                    {{-- One tab stop for the whole chart; the arrow keys move between bars. --}}
                    <div class="relative flex h-64 items-end gap-[3px] sm:gap-1.5" role="group" aria-label="Emails per {{ $unit }} by provider"
                         x-data="{
                             at: null,
                             cur: {{ $days->count() - 1 }},
                             go(i) { this.$root.querySelectorAll('button')[Math.max(0, Math.min({{ $days->count() - 1 }}, i))].focus(); },
                         }"
                         x-on:keydown.right.prevent="go(cur + 1)" x-on:keydown.left.prevent="go(cur - 1)"
                         x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go({{ $days->count() - 1 }})"
                         x-on:keydown.escape="at = null" x-on:click.outside="at = null">
                        @foreach ($days as $i => $d)
                            @php
                                $edge = $i < 2 ? 'left-0' : ($i > $days->count() - 3 ? 'right-0' : 'left-1/2 -translate-x-1/2');
                                $barTotal = $d['sent'] + $d['failed'];
                                $use = $capacity > 0 ? $barTotal / $capacity * 100 : null;
                                $use = $use > 0 && $use < 1 ? '<1' : ($use === null ? null : round($use));
                                // Hairlines keep neighbouring colours apart, once the bar is tall enough to spare them.
                                $gap = $barTotal / $axis['top'] * 232 >= 24 ? 'gap-0.5' : '';
                            @endphp
                            <button type="button" class="relative flex h-full min-w-0 flex-1 flex-col items-center justify-end rounded-md"
                                    :tabindex="cur === {{ $i }} ? 0 : -1" :aria-expanded="at === {{ $i }}"
                                    x-on:focus="cur = at = {{ $i }}" x-on:blur="at = null" x-on:click="at = {{ $i }}"
                                    x-on:pointerenter="$event.pointerType === 'mouse' && (at = {{ $i }})" x-on:pointerleave="$event.pointerType === 'mouse' && (at = null)"
                                    aria-label="{{ $d['date'] }}: {{ number_format($d['sent']) }} delivered, {{ number_format($d['failed']) }} failed">
                                <span class="relative flex h-[232px] w-full max-w-12 flex-col justify-end">
                                    <span class="flex flex-col justify-end overflow-hidden rounded-t-sm transition-opacity {{ $gap }}" :class="at === {{ $i }} && 'opacity-80'" style="height: {{ $barTotal > 0 ? 'max(3px, '.($barTotal / $axis['top'] * 100).'%)' : '0' }}">
                                        @if ($d['failed'])<span class="shrink-0 bg-bad" style="height: {{ $d['failed'] / max(1, $barTotal) * 100 }}%"></span>@endif
                                        <span class="flex min-h-0 flex-1 flex-col-reverse {{ $gap }}">
                                            @forelse ($d['by'] as $pid => $n)
                                                <span style="flex: {{ $n }} 1 0%; background: {{ $colors[$pid] ?? 'var(--chart-1)' }}"></span>
                                            @empty
                                                <span class="flex-1" style="background: var(--chart-other)"></span>
                                            @endforelse
                                        </span>
                                    </span>
                                    @if ($barTotal === 0)<span class="h-1 rounded-sm bg-muted"></span>@endif
                                    <span x-show="at === {{ $i }}" x-cloak class="pointer-events-none absolute bottom-full z-10 mb-2 min-w-40 whitespace-nowrap rounded-lg bg-popover px-3 py-2 text-left text-xs text-foreground shadow-menu {{ $edge }}">
                                        <span class="block">{{ $d['date'] }}</span>
                                        @foreach ($d['by'] as $pid => $n)
                                            <span class="flex items-center gap-1.5"><span class="size-2 rounded-sm" style="background: {{ $colors[$pid] ?? 'var(--chart-1)' }}"></span>{{ $names[$pid] ?? 'Provider' }} · {{ number_format($n) }}</span>
                                        @endforeach
                                        <span class="block">{{ number_format($d['sent']) }} delivered · {{ number_format($d['failed']) }} failed</span>
                                        @if ($use !== null)<span class="block text-muted-foreground">{{ $use }}% of the {{ number_format($capacity) }} quota</span>@endif
                                    </span>
                                </span>
                                <span @class(['mt-2 h-7 text-center text-xs leading-4 text-muted-foreground', 'hidden sm:block' => $days->count() > 14 && $i % 3 !== 0])>
                                    {{ $days->count() > 7 ? $d['label'] : $d['weekday'] }}
                                    @if ($days->count() > 7 && $d['month'])<span class="block text-xs leading-none text-muted-foreground">{{ $d['month'] }}</span>@endif
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <details class="mt-3 text-sm" wire:ignore.self>
                <summary class="inline-flex min-h-8 items-center link-underline pointer-coarse:min-h-11">Show as table</summary>
                <div class="mt-2 max-h-72 overflow-auto" tabindex="0" role="region" aria-label="Volume per {{ $unit }} as a table">
                    <table class="ui-table ">
                        <thead><tr><th>{{ ucfirst($unit) }}</th><th>By provider</th><th class="text-right">Delivered</th><th class="text-right">Failed</th></tr></thead>
                        <tbody>
                            @foreach ($days as $d)
                                <tr>
                                    <td class="whitespace-nowrap">{{ $d['date'] }}</td>
                                    <td class="text-muted-foreground">{{ collect($d['by'])->map(fn ($n, $pid) => ($names[$pid] ?? 'Provider').' '.number_format($n))->implode(', ') }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($d['sent']) }}</td>
                                    <td class="text-right tabular-nums">{{ number_format($d['failed']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>

            {{-- Live quota per provider --}}
            @if ($quotaRows->isNotEmpty())
                <div class="mt-6 border-t border-border pt-4">
                    <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h3 class="text-sm">Quota right now</h3>
                        <p class="text-xs text-muted-foreground">Hourly limits reset on the hour, daily limits at {{ \App\Routing\QuotaManager::dailyReset() }}.</p>
                    </div>
                    <ul class="grid grid-cols-1 gap-x-8 gap-y-4 md:grid-cols-2">
                        @foreach ($quotaRows as $q)
                            <li wire:key="quota-{{ $q['id'] }}">
                                <div class="flex items-center gap-2 text-sm">
                                    <span class="size-2.5 shrink-0 rounded-sm" style="background: {{ $q['color'] }}"></span>
                                    <span class="min-w-0 flex-1 truncate">{{ $q['name'] }}</span>
                                    <span @class(['tabular-nums', ' text-bad' => $q['pct'] >= 90, ' text-warn' => $q['pct'] >= 70 && $q['pct'] < 90, 'text-muted-foreground' => $q['pct'] < 70])>{{ $q['pct'] }}%</span>
                                </div>
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div class="h-full rounded-full" style="width: {{ min(100, $q['pct']) }}%; background: {{ $q['pct'] >= 90 ? 'var(--bad)' : ($q['pct'] >= 70 ? 'var(--warn)' : $q['color']) }}"></div>
                                </div>
                                <p class="mt-1 flex flex-wrap gap-x-3 text-xs tabular-nums text-muted-foreground">
                                    @foreach ($q['usage'] as $w => $u)
                                        <span>{{ $w }} {{ number_format($u['used']) }}/{{ number_format($u['limit']) }}</span>
                                    @endforeach
                                    <span class="text-muted-foreground">{{ $q['full'] ? 'full' : number_format($q['left']).' left' }}</span>
                                </p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-ui.card>

        <x-ui.card wire:key="donut-{{ $range }}">
            <h2 class="text-base">By status</h2>
            @php
                $offset = 25;
                $segments = collect($statusMeta)->map(fn ($m, $s) => ['status' => $s, 'label' => $m[0], 'color' => $m[1], 'n' => $statusCounts[$s] ?? 0])->filter(fn ($s) => $s['n'] > 0)->values();
            @endphp
            <div class="relative mx-auto mt-4 size-48">
                <svg viewBox="0 0 42 42" class="size-full" aria-hidden="true">
                    <circle cx="21" cy="21" r="15.915" fill="none" stroke="var(--muted)" stroke-width="5" />
                    @foreach ($segments as $i => $s)
                        @php $pct = $s['n'] / max(1, $total) * 100; @endphp
                        <circle cx="21" cy="21" r="15.915" fill="none" stroke="{{ $s['color'] }}" stroke-width="5"
                                stroke-dasharray="{{ $pct }} {{ 100 - $pct }}" stroke-dashoffset="{{ $offset }}" />
                        @php $offset -= $pct; @endphp
                    @endforeach
                </svg>
                <div class="absolute inset-0 grid place-items-center text-center">
                    <div>
                        <p class="text-2xl leading-none tabular-nums">{{ number_format($total) }}</p>
                        <p class="mt-1 text-xs text-muted-foreground">emails</p>
                    </div>
                </div>
            </div>
            <ul class="mt-5 space-y-2 text-sm">
                @forelse ($segments as $s)
                    <li class="flex items-center gap-2">
                        <span class="size-2.5 rounded-sm" style="background: {{ $s['color'] }}"></span>
                        <span class="flex-1">{{ $s['label'] }}</span>
                        <span class="tabular-nums text-muted-foreground">{{ number_format($s['n']) }}</span>
                        <span class="w-12 text-right tabular-nums text-muted-foreground">{{ round($s['n'] / max(1, $total) * 100) }}%</span>
                    </li>
                @empty
                    <li class="text-center text-muted-foreground">No emails in this period.</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
        {{-- Providers --}}
        <x-ui.card :padding="false" wire:key="prov-{{ $range }}">
            <div class="flex items-center justify-between px-6 pb-3 pt-5">
                <h2 class="text-base">Providers</h2>
                @can('manage_providers')<a href="{{ route('providers') }}" wire:navigate class="inline-flex items-center text-sm link-underline pointer-coarse:-my-3 pointer-coarse:min-h-11">Manage</a>@endcan
            </div>
            @forelse ($providers as $i => $p)
                @php $n = $byProvider[$p->id] ?? 0; @endphp
                <div class="border-t border-border px-6 py-3.5">
                    <div class="flex items-center gap-3">
                        <x-ui.provider-icon :type="$p->type" />
                        <p class="min-w-0 flex-1 truncate text-sm">{{ $p->name }}</p>
                        <span class="text-sm tabular-nums text-muted-foreground">{{ number_format($n) }}</span>
                        <x-ui.status :status="$p->is_active ? $p->health : 'paused'" />
                    </div>
                    <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-primary" style="width: {{ $n / $providerTotal * 100 }}%"></div>
                    </div>
                </div>
            @empty
                <x-ui.empty title="No providers yet" description="Connect an SMTP server or an email API to start sending." />
            @endforelse
        </x-ui.card>

        {{-- Top recipient domains --}}
        <x-ui.card :padding="false" wire:key="dom-{{ $range }}">
            <div class="px-6 pb-3 pt-5">
                <h2 class="text-base">Top recipient domains</h2>
            </div>
            @php $maxDomain = max(1, $topDomains->max('n') ?? 1); @endphp
            @forelse ($topDomains as $i => $d)
                <div class="relative border-t border-border px-6 py-3">
                    <div class="absolute inset-y-1 left-0 rounded-r-sm bg-muted" style="width: {{ $d->n / $maxDomain * 100 }}%"></div>
                    <div class="relative flex items-center justify-between text-sm">
                        <span class="truncate">{{ $d->domain ?: 'unknown' }}</span>
                        <span class="tabular-nums text-muted-foreground">{{ number_format($d->n) }}</span>
                    </div>
                </div>
            @empty
                <x-ui.empty title="No recipients yet" />
            @endforelse
        </x-ui.card>

        {{-- Recent --}}
        <x-ui.card :padding="false">
            <div class="flex items-center justify-between px-6 pb-3 pt-5">
                <h2 class="text-base">Recent emails</h2>
                @can('view_emails')<a href="{{ route('emails') }}" wire:navigate class="inline-flex items-center text-sm link-underline pointer-coarse:-my-3 pointer-coarse:min-h-11">View all</a>@endcan
            </div>
            @forelse ($recent as $e)
                <a href="{{ route('emails.show', $e) }}" wire:navigate class="flex items-center gap-3 border-t border-border px-6 py-3 transition-colors hover:bg-accent">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm">{{ $e->subject }}</p>
                        <p class="truncate text-sm text-muted-foreground">{{ implode(', ', $e->to) }} · {{ $e->created_at->diffForHumans(short: true) }}</p>
                    </div>
                    <x-ui.status :status="$e->status" />
                </a>
            @empty
                <x-ui.empty title="Nothing sent yet" description="Create an API key and send your first email." />
            @endforelse
        </x-ui.card>
    </div>
</div>
