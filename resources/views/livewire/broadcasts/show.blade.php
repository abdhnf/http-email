<div @if ($broadcast->status === 'running') wire:poll.5s="refreshCounters" @endif>
    <x-ui.page-header :title="$broadcast->name"
        :description="$broadcast->subject">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('broadcasts')"><x-ui.icon name="chevron-left" class="size-4" /> Broadcasts</x-ui.button>
            @can('manage_broadcasts')
                @if ($broadcast->status === 'running')
                    <x-ui.button variant="secondary" wire:click="pause"><x-ui.icon name="pause" class="size-4" /> Pause</x-ui.button>
                @elseif ($broadcast->status === 'paused')
                    <x-ui.button variant="secondary" wire:click="resume"><x-ui.icon name="play" class="size-4" /> Resume</x-ui.button>
                @endif
                @if (! in_array($broadcast->status, ['completed', 'canceled'], true))
                    <x-ui.button variant="danger" wire:click="cancel" wire:confirm="Batalkan broadcast ini? Email yang belum terkirim tidak akan dikirim.">
                        Cancel
                    </x-ui.button>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <x-ui.status :status="$broadcast->status" />
        @if ($broadcast->list)<span class="rounded bg-surface-2 px-1.5 text-[12px] text-muted">{{ $broadcast->list->name }}</span>@endif
        @if ($broadcast->scheduled_at && $broadcast->status === 'scheduled')
            <span class="text-[12.5px] text-muted">dijadwalkan {{ $broadcast->scheduled_at->format('d M Y H:i') }}</span>
        @endif
        @if ($broadcast->started_at)<span class="text-[12.5px] text-muted">mulai {{ $broadcast->started_at->diffForHumans() }}</span>@endif
        @if ($broadcast->finished_at)<span class="text-[12.5px] text-muted">selesai {{ $broadcast->finished_at->diffForHumans() }}</span>@endif
    </div>

    @if ($broadcast->status === 'paused')
        <div class="mb-4 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
            Broadcast dijeda: tidak ada penerima baru yang masuk antrean. Email yang sudah masuk antrean tetap terkirim.
        </div>
    @elseif ($broadcast->status === 'canceled')
        <div class="mb-4 rounded-xl border border-line bg-surface-2 px-4 py-3 text-[13px] text-muted">
            Broadcast dibatalkan. Penerima yang belum terkirim ditandai canceled.
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'total' => 'Penerima',
            'sent' => 'Terkirim',
            'failed' => 'Gagal',
            'skipped' => 'Dilewati',
        ] as $field => $label)
            <x-ui.card>
                <p class="text-[12px] text-muted">{{ $label }}</p>
                <p @class(['mt-1 text-[24px] font-semibold tabular-nums leading-none', 'text-bad' => $field === 'failed' && $broadcast->{$field} > 0])>
                    {{ number_format($broadcast->{$field}) }}
                </p>
            </x-ui.card>
        @endforeach
    </div>

    <x-ui.card class="mt-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-[13.5px] font-medium">Progres</p>
            <p class="text-[13px] text-muted tabular-nums">{{ $broadcast->progressPercent() }}%</p>
        </div>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-surface-2">
            <div @class([
                'h-full rounded-full transition-[width] duration-500',
                'bg-ok' => $broadcast->status === 'completed',
                'bg-accent' => in_array($broadcast->status, ['running', 'scheduled'], true),
                'bg-warn' => $broadcast->status === 'paused',
                'bg-muted/60' => $broadcast->status === 'canceled',
            ]) style="width: {{ max(1, $broadcast->progressPercent()) }}%"></div>
        </div>
        <p class="mt-2 text-[12.5px] text-muted">
            {{ number_format($counts['pending'] ?? 0) }} menunggu · {{ number_format($counts['queued'] ?? 0) }} di antrean
            @if ($broadcast->per_minute) · maksimal {{ number_format($broadcast->per_minute) }} email/menit @endif
        </p>
    </x-ui.card>

    <div class="mt-6">
        <div class="rz-cat-pills mb-3" role="group" aria-label="Filter">
            @foreach (['' => 'All'] + array_combine(\App\Models\BroadcastRecipient::STATUSES, array_map('ucfirst', \App\Models\BroadcastRecipient::STATUSES)) as $value => $label)
                <button type="button" wire:click="$set('status', '{{ $value }}')" @class(['rz-cat-pill', 'is-active' => $status === $value]) aria-pressed="{{ $status === $value ? 'true' : 'false' }}">
                    {{ $label }}
                    <span class="text-[11px] tabular-nums">{{ number_format($value === '' ? $counts->sum() : ($counts[$value] ?? 0)) }}</span>
                </button>
            @endforeach
        </div>

        <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative sm:w-80">
                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                <input wire:model.live.debounce.400ms="search" type="search" class="form-control pl-9" placeholder="Search recipient" aria-label="Search recipients">
            </div>
            <span class="text-[13px] text-muted sm:ml-auto">{{ number_format($recipients->total()) }} penerima</span>
        </div>

        <x-ui.card :padding="false" class="overflow-x-auto" tabindex="0" role="region" aria-label="Penerima">
            @if ($recipients->isEmpty())
                <x-ui.empty title="Belum ada penerima" description="Penerima muncul di sini setelah broadcast dimulai." />
            @else
                <table class="table min-w-[640px]">
                    <thead>
                        <tr>
                            <th>Penerima</th>
                            <th>Status</th>
                            <th>Catatan</th>
                            <th class="text-right">Email</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recipients as $r)
                            <tr wire:key="rc-{{ $r->id }}" class="border-t border-line">
                                <td class="max-w-64">
                                    <p class="truncate font-medium">{{ $r->address }}</p>
                                    <p class="truncate text-[12px] text-muted">{{ $r->name ?: '—' }}</p>
                                </td>
                                <td><x-ui.status :status="$r->status" /></td>
                                <td class="max-w-72 text-[12.5px] text-muted">
                                    <span class="line-clamp-1" title="{{ $r->error }}">{{ $r->error ?: '—' }}</span>
                                </td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($r->email_id)
                                        @can('view_emails')
                                            <x-ui.button variant="ghost" size="sm" :href="route('emails.show', $r->email_id)">Lihat</x-ui.button>
                                        @else
                                            <span class="font-mono text-[11.5px] text-muted">{{ Str::limit($r->email_id, 8, '…') }}</span>
                                        @endcan
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </x-ui.card>

        <div class="mt-4">{{ $recipients->links() }}</div>
    </div>
</div>
