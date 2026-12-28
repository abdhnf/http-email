<div wire:poll.30s.visible>
    @php
        $period = $range === 1 ? 'today' : 'in the last '.$ranges[$range];
        $duration = \App\Support\Duration::short(...);
        $slow = $summary['p95'] !== null && $summary['p95'] > \App\Inbound\InboxStats::SLOW_SECONDS;
    @endphp

    <x-ui.page-header title="Inbox health" description="Numbers for all mailboxes together. Subjects, senders and content are never shown here.">
        <x-slot:actions>
            <x-ui.segmented ground role="group" aria-label="Time range">
                @foreach ($ranges as $value => $label)
                    <button type="button" wire:click="$set('range', {{ $value }})" @class(['is-active' => $range === $value]) aria-pressed="{{ $range === $value ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </x-ui.segmented>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card :padding="false">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-6 pt-6">
            <h2 class="text-base">Cloudflare {{ Str::plural('Worker', $workers->count()) }}</h2>
            @can('manage_settings')<a href="{{ route('inbound-workers') }}" wire:navigate class="inline-flex items-center text-sm link-underline pointer-coarse:-my-3 pointer-coarse:min-h-11">Manage Workers</a>@endcan
        </div>
        <ul class="divide-y divide-border">
            @foreach ($workers as $status)
                @php
                    $worker = $status->state();
                    $report = $status->report();
                @endphp
                <li wire:key="worker-{{ $status->worker?->id ?? 'built-in' }}" class="px-6 py-5">
                    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                        <div class="min-w-0">
                            <h3 class="break-words text-sm">{{ $status->name() }}</h3>
                            @if ($status->worker)<p class="mt-0.5 break-all text-sm text-muted-foreground">{{ implode(', ', $status->domains()) }}</p>@endif
                        </div>
                        <x-ui.worker-status :state="$worker" :last-seen="$status->lastSeen()" />
                    </div>
                    @if ($worker === 'off')
                        <p class="mt-3 text-muted-foreground">Set <code class="font-mono">MAILROUTE_INBOUND_SECRET</code> on the server or add a Worker to receive mail. The steps are in <code class="font-mono">workers/inbound/README.md</code>.</p>
                    @elseif ($worker === 'never')
                        <p class="mt-3 ui-alert bg-warn-soft text-warn">The Worker has not reached this server yet. It calls every 5 minutes once it is deployed with the same secret{{ $status->worker ? ' and its ID' : '' }}.</p>
                    @elseif ($worker === 'disconnected')
                        <p class="mt-3 ui-alert bg-bad-soft text-bad">The Worker calls every 5 minutes, and nothing has come in for more than {{ \App\Inbound\WorkerStatus::SILENT_AFTER_MINUTES }}. Check the Worker's log in Cloudflare and whether this server can be reached from outside.@if (! $status->worker && $workers->count() > 1) If it now uses an ID of its own, empty <code class="font-mono">MAILROUTE_INBOUND_SECRET</code>.@endif</p>
                    @endif

                    @if (! in_array($worker, ['off', 'disabled'], true) && $report)
                        <dl class="ui-figures ui-figures--grid mt-4">
                            <div><dt>Waiting in R2 <span>for more than 2 minutes</span></dt><dd @class(['text-bad' => $report->held()])>{{ number_format($report->pending) }}</dd></div>
                            <div><dt>Oldest waiting <span>at the time of the report</span></dt><dd @class(['text-bad' => $report->held()])>{{ $report->pending > 0 ? $duration($report->oldestAge) : 'none' }}</dd></div>
                            <div><dt>In failed/ <span>refused here or undelivered for 7 days</span></dt><dd @class(['text-warn' => $report->failed > 0])>{{ number_format($report->failed) }}</dd></div>
                        </dl>
                        @if ($report->stale())
                            <p class="mt-4 ui-alert bg-warn-soft text-warn">These R2 numbers are old: the last report came {{ $report->at->diffForHumans() }}. They may no longer be right.</p>
                        @else
                            <p class="mt-4 text-sm text-muted-foreground">Counted by the Worker {{ $report->at->diffForHumans() }}.@if ($report->failed > 0) How to send <code class="font-mono">failed/</code> again is in <code class="font-mono">workers/inbound/README.md</code>.@endif</p>
                        @endif
                    @elseif ($worker === 'connected')
                        <p class="mt-3 text-sm text-muted-foreground">This Worker does not report what is waiting in R2 yet. Deploy the current version of <code class="font-mono">workers/inbound</code> to see it here.</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-ui.card>

    <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-[1fr_340px]">
        <x-ui.card wire:key="volume-{{ $range }}">
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                <h2 class="text-base">Received per {{ $range === 1 ? 'hour' : 'day' }}</h2>
                <p class="text-sm text-muted-foreground">{{ number_format($summary['received']) }} {{ $period }}</p>
            </div>
            <x-ui.bars class="mt-6" :rows="$volume" :unit="$range === 1 ? 'hour' : 'day'" label="Emails received per {{ $range === 1 ? 'hour' : 'day' }}" />
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-base">Right now</h2>
            <dl class="ui-figures mt-4">
                <div><dt>Unread <span>not archived or in the trash</span></dt><dd>{{ number_format($unread) }}</dd></div>
                <div>
                    <dt>Stuck <span>stored but not processed for {{ \App\Models\InboundEmail::STUCK_MINUTES }} minutes</span></dt>
                    <dd @class(['text-bad' => $stuck > 0])>{{ number_format($stuck) }}</dd>
                </div>
                <div><dt>Storage <span>emails and attachments</span></dt><dd>{{ Number::fileSize($storage, 1) }}</dd></div>
            </dl>
            @if ($stuck > 0)
                <p class="mt-4 text-sm text-bad">Stuck mail is tried again every 30 minutes. Check that a queue worker is running.</p>
            @endif
        </x-ui.card>
    </div>

    <x-ui.card class="mt-4">
        <h2 class="text-base">Processing <span class="text-muted-foreground">{{ $period }}</span></h2>
        <dl class="ui-figures ui-figures--grid mt-4">
            <div><dt>Time to store, median <span>from the Worker to this server</span></dt><dd>{{ $duration($summary['median']) }}</dd></div>
            <div><dt>Time to store, 95th percentile <span>95 of 100 emails are faster</span></dt><dd @class(['text-warn' => $slow])>{{ $duration($summary['p95']) }}</dd></div>
            <div><dt>Could not be read <span>only the .eml can be downloaded</span></dt><dd @class(['text-bad' => $summary['failed'] > 0])>{{ number_format($summary['failed']) }}</dd></div>
            <div><dt>Failed DMARC <span>the sender is probably forged</span></dt><dd>{{ number_format($summary['dmarc']) }}</dd></div>
            <div><dt>With attachments</dt><dd>{{ $summary['attachments'] === null ? 'n/a' : number_format($summary['attachments']).'%' }}</dd></div>
            <div><dt>Average size</dt><dd>{{ $summary['size'] === null ? 'n/a' : Number::fileSize($summary['size'], 1) }}</dd></div>
        </dl>
        @if ($slow)
            <p class="mt-4 ui-alert bg-warn-soft text-warn">Some mail takes longer than {{ $duration(\App\Inbound\InboxStats::SLOW_SECONDS) }} to get here. The Worker keeps it and tries again when this server does not answer.</p>
        @endif
    </x-ui.card>

    @php
        $reply = $firstReply[0] ?? ['median' => null, 'answered' => 0, 'unanswered' => 0];
        $wait = $waiting[0] ?? ['overdue' => 0, 'earlier' => 0];
        $hours = \App\Inbound\ReplyStats::OVERDUE_HOURS;
    @endphp
    <x-ui.card class="mt-4">
        <h2 class="text-base">Answering <span class="text-muted-foreground">{{ $period }}</span></h2>
        <dl class="ui-figures ui-figures--grid mt-4">
            <div><dt>First reply, median <span>{{ $reply['answered'] === 1 ? 'over 1 conversation' : 'over '.number_format($reply['answered']).' conversations' }}</span></dt><dd>{{ $duration($reply['median']) }}</dd></div>
            <div><dt>Without a reply <span>started in this period, not in the median</span></dt><dd>{{ number_format($reply['unanswered']) }}</dd></div>
            <div>
                <dt>Waiting over {{ $hours }} hours <span>went past {{ $hours }} hours in this period{{ $wait['earlier'] > 0 ? ', plus '.number_format($wait['earlier']).' from before' : '' }}</span></dt>
                <dd @class(['text-warn' => $wait['overdue'] > 0])>{{ number_format($wait['overdue']) }}</dd>
            </div>
        </dl>
        <p class="mt-4 text-sm text-muted-foreground">Forwards are not replies. Newsletters, automatic mail and bounces are left out. Archived and trashed conversations do not wait.</p>
    </x-ui.card>

    <x-ui.card :padding="false" class="mt-4 overflow-hidden">
        <div class="px-6 pb-3 pt-5">
            <h2 class="text-base">Mailboxes</h2>
            <p class="text-sm text-muted-foreground">Busiest first, {{ $period }}. Unread is counted right now, first reply is a median.</p>
        </div>
        @if ($mailboxes->isEmpty())
            <x-ui.empty title="No mailboxes yet" description="Add an address to start receiving mail.">
                <x-ui.button :href="route('mailboxes')">Add a mailbox</x-ui.button>
            </x-ui.empty>
        @else
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Mailboxes">
                <table class="ui-table">
                    <thead><tr><th>Mailbox</th><th class="text-right">Received</th><th class="text-right">Unread</th><th class="text-right">Unreadable</th><th class="text-right">Failed DMARC</th><th class="text-right">First reply</th><th class="text-right">Without a reply</th><th class="text-right">Waiting over {{ $hours }} h</th></tr></thead>
                    <tbody>
                        @foreach ($mailboxes as $m)
                            <tr wire:key="mb-{{ $m->id }}">
                                <td class="whitespace-nowrap">{{ $m->address }} @unless ($m->is_active)<x-ui.badge class="ml-1">Inactive</x-ui.badge>@endunless</td>
                                <td class="text-right tabular-nums">{{ number_format($m->received) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($m->unread) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($m->unreadable) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($m->dmarc) }}</td>
                                <td class="whitespace-nowrap text-right tabular-nums">{{ $duration($firstReply[$m->id]['median'] ?? null) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($firstReply[$m->id]['unanswered'] ?? 0) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($waiting[$m->id]['overdue'] ?? 0) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
