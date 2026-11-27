<div>
    <x-ui.page-header eyebrow="Audience" title="Broadcasts"
        description="Setiap penerima jadi satu email sendiri, dengan nama dan kolom kustomnya tersendiri. Routing, kuota dan failover tetap sama seperti email biasa.">
        <x-slot:actions>
            @can('manage_broadcasts')
                <x-ui.button :href="route('broadcasts.create')"><x-ui.icon name="plus" class="size-4" /> New broadcast</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="-mx-4 mb-4 flex gap-1 overflow-x-auto border-b border-line px-4 [scrollbar-width:none] sm:mx-0 sm:px-0 [&::-webkit-scrollbar]:hidden">
        @foreach (['' => 'All'] + array_combine(\App\Models\Broadcast::STATUSES, array_map('ucfirst', \App\Models\Broadcast::STATUSES)) as $value => $label)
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
            <input wire:model.live.debounce.400ms="search" type="search" class="field pl-9" placeholder="Search campaign name or subject" aria-label="Search broadcasts">
        </div>
        @if ($search || $status)
            <x-ui.button variant="ghost" size="sm" wire:click="clearFilters">Clear filters</x-ui.button>
        @endif
        <span class="text-[13px] text-muted sm:ml-auto">{{ number_format($broadcasts->total()) }} of {{ number_format($total) }} {{ Str::plural('broadcast', $total) }}</span>
    </div>

    @if ($broadcasts->isEmpty())
        <x-ui.card>
            <x-ui.empty title="No broadcasts yet"
                :description="$search || $status ? 'Nothing matches these filters.' : 'Pick a list, choose a template, and send. Progress stays visible while it runs.'">
                @can('manage_broadcasts')
                    <x-ui.button :href="route('broadcasts.create')"><x-ui.icon name="plus" class="size-4" /> Create a broadcast</x-ui.button>
                @endcan
            </x-ui.empty>
        </x-ui.card>
    @else
        <x-ui.card :padding="false">
            @foreach ($broadcasts as $b)
                <a href="{{ route('broadcasts.show', $b) }}" wire:navigate wire:key="bc-{{ $b->id }}"
                   class="flex flex-col gap-3 border-t border-line px-5 py-4 transition-colors first:border-t-0 hover:bg-surface-2/50 sm:px-6 lg:flex-row lg:items-center">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="truncate text-[15px] font-semibold">{{ $b->name }}</p>
                            <x-ui.status :status="$b->status" />
                        </div>
                        <p class="mt-0.5 truncate text-[13px] text-muted">{{ $b->subject }}</p>
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px] text-muted">
                            @if ($b->list)<span class="rounded bg-surface-2 px-1.5">{{ $b->list->name }}</span>@else<span>Semua kontak berlangganan</span>@endif
                            @if ($b->scheduled_at)<span>dijadwalkan {{ $b->scheduled_at->format('d M Y H:i') }}</span>@endif
                            <span>{{ $b->from }}</span>
                        </p>
                    </div>

                    <div class="w-full lg:w-72 lg:shrink-0">
                        <div class="flex items-baseline justify-between text-[12.5px] text-muted">
                            <span>{{ number_format($b->sent) }} terkirim</span>
                            <span class="tabular-nums">{{ number_format($b->total) }} penerima</span>
                        </div>
                        <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface-2">
                            <div @class([
                                'h-full rounded-full transition-[width]',
                                'bg-ok' => $b->status === 'completed',
                                'bg-accent' => in_array($b->status, ['running', 'scheduled'], true),
                                'bg-warn' => $b->status === 'paused',
                                'bg-subtle' => in_array($b->status, ['draft', 'canceled'], true),
                            ]) style="width: {{ max(1, $b->progressPercent()) }}%"></div>
                        </div>
                        @if ($b->failed > 0)
                            <p class="mt-1 text-[12px] text-bad">{{ number_format($b->failed) }} gagal</p>
                        @else
                            <p class="mt-1 text-[12px] text-subtle">{{ $b->progressPercent() }}%</p>
                        @endif
                    </div>

                    <div class="shrink-0 text-[12.5px] text-muted lg:w-24 lg:text-right">{{ $b->created_at->diffForHumans(short: true) }}</div>
                </a>
            @endforeach
        </x-ui.card>

        <div class="mt-4">{{ $broadcasts->links() }}</div>
    @endif
</div>
