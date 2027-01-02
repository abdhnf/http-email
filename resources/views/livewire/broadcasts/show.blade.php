<div @if ($broadcast->status === 'running') wire:poll.5s="refreshCounters" @endif>
    <x-ui.page-header :title="$broadcast->name"
        :description="$broadcast->subject">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('broadcasts')"><x-ui.icon name="chevron-left" /> Broadcasts</x-ui.button>
            @can('manage_broadcasts')
                @if ($broadcast->status === 'running')
                    <x-ui.button variant="secondary" wire:click="pause"><x-ui.icon name="pause" /> Pause</x-ui.button>
                @elseif ($broadcast->status === 'paused')
                    <x-ui.button variant="secondary" wire:click="resume"><x-ui.icon name="play" /> Resume</x-ui.button>
                @endif
                @if (! in_array($broadcast->status, ['completed', 'canceled'], true))
                    <x-ui.button variant="danger" wire:click="cancel" data-confirm="Cancel broadcast" data-confirm-cancel="Keep it" wire:confirm="Cancel this broadcast? Emails that have not been sent yet will not go out.">
                        Cancel
                    </x-ui.button>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <x-ui.status :status="$broadcast->status" />
        @if ($broadcast->list)<span class="rounded-sm bg-muted px-1.5 text-xs text-muted-foreground">{{ $broadcast->list->name }}</span>@endif
        @if ($broadcast->scheduled_at && $broadcast->status === 'scheduled')
            <span class="text-sm text-muted-foreground">scheduled for {{ \App\Support\Clock::show($broadcast->scheduled_at) }}</span>
        @endif
        @if ($broadcast->started_at)<span class="text-sm text-muted-foreground">started {{ $broadcast->started_at->diffForHumans() }}</span>@endif
        @if ($broadcast->finished_at)<span class="text-sm text-muted-foreground">finished {{ $broadcast->finished_at->diffForHumans() }}</span>@endif
    </div>

    @if ($broadcast->status === 'paused')
        <div class="mb-4 ui-alert bg-warn-soft text-warn">
            This broadcast is paused, so no new recipients are queued. Emails already in the queue still go out.
        </div>
    @elseif ($broadcast->status === 'canceled')
        <div class="mb-4 ui-alert bg-muted text-muted-foreground">
            This broadcast is canceled. Recipients it had not reached are marked as canceled.
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
            'total' => 'Recipients',
            'sent' => 'Sent',
            'failed' => 'Failed',
            'skipped' => 'Skipped',
        ] as $field => $label)
            <x-ui.card>
                <p class="text-xs text-muted-foreground">{{ $label }}</p>
                <p @class(['mt-1 text-2xl tabular-nums leading-none', 'text-bad' => $field === 'failed' && $broadcast->{$field} > 0])>
                    {{ number_format($broadcast->{$field}) }}
                </p>
            </x-ui.card>
        @endforeach
    </div>

    <x-ui.card class="mt-3">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-sm">Progress</p>
            <p class="text-sm text-muted-foreground tabular-nums">{{ $broadcast->progressPercent() }}%</p>
        </div>
        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted">
            <div @class([
                'h-full rounded-full transition-[width] duration-500',
                'bg-ok' => $broadcast->status === 'completed',
                'bg-primary' => in_array($broadcast->status, ['running', 'scheduled'], true),
                'bg-warn' => $broadcast->status === 'paused',
                'bg-muted-foreground/60' => $broadcast->status === 'canceled',
            ]) style="width: {{ max(1, $broadcast->progressPercent()) }}%"></div>
        </div>
        <p class="mt-2 text-sm text-muted-foreground">
            {{ number_format($counts['pending'] ?? 0) }} waiting · {{ number_format($counts['queued'] ?? 0) }} in the queue
            @if ($broadcast->per_minute) · up to {{ number_format($broadcast->per_minute) }} emails a minute @endif
        </p>
    </x-ui.card>

    <div class="mt-6">
        <x-ui.segmented ground class="mb-3" role="group" aria-label="Filter">
            @foreach (['' => 'All'] + array_combine(\App\Models\BroadcastRecipient::STATUSES, array_map('ucfirst', \App\Models\BroadcastRecipient::STATUSES)) as $value => $label)
                <button type="button" wire:click="$set('status', '{{ $value }}')" @class(['is-active' => $status === $value]) aria-pressed="{{ $status === $value ? 'true' : 'false' }}">
                    {{ $label }}
                    <span class="text-xs tabular-nums">{{ number_format($value === '' ? $counts->sum() : ($counts[$value] ?? 0)) }}</span>
                </button>
            @endforeach
        </x-ui.segmented>

        <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative sm:w-80">
                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input wire:model.live.debounce.400ms="search" type="search" class="ui-field pl-9" placeholder="Search recipient" aria-label="Search recipients">
            </div>
            <span class="text-sm text-muted-foreground sm:ml-auto">{{ number_format($recipients->total()) }} {{ Str::plural('recipient', $recipients->total()) }}</span>
        </div>

        <x-ui.card :padding="false" class="overflow-x-auto" tabindex="0" role="region" aria-label="Recipients">
            @if ($recipients->isEmpty())
                <x-ui.empty title="No recipients yet" description="They appear here once the broadcast starts." />
            @else
                <table class="ui-table min-w-[640px]">
                    <thead>
                        <tr>
                            <th>Recipient</th>
                            <th>Status</th>
                            <th>Note</th>
                            <th class="text-right">Email</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recipients as $r)
                            <tr wire:key="rc-{{ $r->id }}">
                                <td class="max-w-64">
                                    <p class="truncate">{{ $r->address }}</p>
                                    <p class="truncate text-xs text-muted-foreground">{{ $r->name ?: 'No name' }}</p>
                                </td>
                                <td><x-ui.status :status="$r->status" /></td>
                                <td class="max-w-72 text-sm text-muted-foreground">
                                    <span class="line-clamp-1" data-tip="{{ $r->error }}">{{ $r->error }}</span>
                                </td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($r->email_id)
                                        @can('view_emails')
                                            <x-ui.button variant="ghost" size="sm" :href="route('emails.show', $r->email_id)">View</x-ui.button>
                                        @else
                                            <span class="font-mono text-xs text-muted-foreground">{{ Str::limit($r->email_id, 8, '…') }}</span>
                                        @endcan
                                    @else
                                        <span class="text-muted-foreground">Not sent</span>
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
