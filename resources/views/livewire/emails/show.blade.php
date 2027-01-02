@php $canRead = $email->contentVisibleTo(auth()->user()); @endphp
<div @if (in_array($email->status, ['queued', 'sending', 'scheduled'])) wire:poll.5s @endif>
    <a href="{{ route('emails') }}" wire:navigate class="mb-5 inline-flex items-center gap-1 text-sm text-muted-foreground pointer-coarse:mb-2 pointer-coarse:min-h-11 hover:text-foreground">
        <x-ui.icon name="chevron-left" class="size-3.5" />
        Send log
    </a>

    <x-ui.page-header :title="$email->subject">
        <x-slot:actions>
            <x-ui.status :status="$email->status" class="text-sm" />
            @if ($canRead)
                <x-ui.button variant="secondary" size="sm" :href="route('emails.eml', $email)" download><x-ui.icon name="download" /> Download .eml</x-ui.button>
            @endif
            @can('send_emails')
                <x-ui.button variant="secondary" size="sm" :href="route('compose', ['from_email' => $email->id])"><x-ui.icon name="copy" /> Duplicate</x-ui.button>
            @endcan
            @can('manage_emails')
                @if ($email->status === 'scheduled')
                    <x-ui.button variant="danger" size="sm" wire:click="cancel" data-confirm="Cancel send" data-confirm-cancel="Keep it" wire:confirm="Cancel this scheduled email?">Cancel send</x-ui.button>
                @endif
                @if (in_array($email->status, ['failed', 'canceled']))
                    <x-ui.button size="sm" wire:click="retry"><x-ui.icon name="refresh" /> Retry now</x-ui.button>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if ($email->failed_reason && $email->status !== 'sent')
        <div class="mb-4 ui-alert bg-bad-soft text-bad">{{ $email->failed_reason }}</div>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_360px]">
        <div class="min-w-0 space-y-4">
            <x-ui.card :padding="false">
                <dl class="text-sm">
                    @foreach (array_filter([
                        'From' => $email->from,
                        'To' => implode(', ', $email->to),
                        'Cc' => $email->cc ? implode(', ', $email->cc) : null,
                        'Bcc' => $email->bcc ? implode(', ', $email->bcc) : null,
                        'Reply-To' => $email->reply_to ? implode(', ', $email->reply_to) : null,
                    ]) as $label => $value)
                        <div class="grid grid-cols-1 gap-0.5 border-t border-border px-5 py-3 first:border-t-0 sm:grid-cols-[120px_1fr] sm:gap-4">
                            <dt class="text-muted-foreground">{{ $label }}</dt>
                            <dd class="break-words">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card :padding="false" class="overflow-hidden">
                @if ($canRead)
                    <x-email-body :email="$email" height="h-[420px] sm:h-[600px]" />
                @else
                    <div class="flex flex-col items-center px-6 py-16 text-center">
                        <x-ui.icon name="shield" class="size-6 text-muted-foreground" />
                        <p class="mt-2 text-sm">Content hidden</p>
                        <p class="mt-1 text-sm text-muted-foreground">{{ $email->mailbox_id ? 'This was sent from the inbox. Only members of that mailbox can read it.' : 'Your role can see delivery details but not email content.' }}</p>
                    </div>
                @endif
            </x-ui.card>
        </div>

        <div class="space-y-4">
            <x-ui.card>
                <h2 class="text-base">Delivery</h2>
                <ol class="mt-4 space-y-0">
                    <li class="relative flex gap-3 pb-5">
                        <span class="absolute left-[5px] top-4 h-full w-px bg-border" aria-hidden="true"></span>
                        <span class="mt-1.5 size-[11px] shrink-0 rounded-full border-2 border-foreground bg-card"></span>
                        <div class="text-sm">
                            <p>Accepted</p>
                            <p class="text-sm text-muted-foreground">{{ \App\Support\Clock::show($email->created_at, 'j M Y, H:i:s') }}{{ $email->apiKey ? ' · key '.$email->apiKey->name : '' }}</p>
                            @if ($email->scheduled_at)<p class="text-sm text-muted-foreground">Scheduled for {{ \App\Support\Clock::show($email->scheduled_at) }}</p>@endif
                            <p class="text-sm text-muted-foreground">{{ $email->forced_provider_id ? 'Chosen provider: '.($email->chosenProvider?->name ?? 'deleted') : 'Route: '.($email->routingRule?->name ?? ($email->attempts ? 'none (all providers)' : 'pending')) }}</p>
                        </div>
                    </li>
                    @foreach ($email->attemptLogs as $a)
                        <li class="relative flex gap-3 pb-5 last:pb-0">
                            @unless ($loop->last)<span class="absolute left-[5px] top-4 h-full w-px bg-border" aria-hidden="true"></span>@endunless
                            <span @class(['mt-1.5 size-[11px] shrink-0 rounded-full', 'bg-ok' => $a->status === 'sent', 'bg-bad' => $a->status === 'failed', 'bg-muted-foreground/60' => $a->status === 'skipped'])></span>
                            <div class="min-w-0 text-sm">
                                <p>{{ ucfirst($a->status) }} via {{ $a->provider?->name ?? 'deleted provider' }}</p>
                                <p class="text-sm text-muted-foreground">{{ \App\Support\Clock::show($a->created_at, 'H:i:s') }} · {{ $a->duration_ms }} ms{{ $a->error_code ? ' · '.$a->error_code : '' }}</p>
                                @if ($a->error_message)
                                    <p class="mt-1 break-words text-sm text-bad">{{ \Illuminate\Support\Str::limit($a->error_message, 300) }}</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>

            <x-ui.card>
                <h2 class="text-base">Details</h2>
                <dl class="mt-3 space-y-2.5 text-sm">
                    <div><dt class="text-xs text-muted-foreground">Email ID</dt><dd class="break-all font-mono text-sm">{{ $email->id }}</dd></div>
                    @if ($email->provider_message_id)
                        <div><dt class="text-xs text-muted-foreground">Provider message ID</dt><dd class="break-all font-mono text-sm">{{ $email->provider_message_id }}</dd></div>
                    @endif
                    @if ($email->tags)
                        <div>
                            <dt class="text-xs text-muted-foreground">Tags</dt>
                            <dd class="mt-1 flex flex-wrap gap-1">@foreach ($email->tags as $t)<x-ui.badge>{{ $t['name'] }}{{ ($t['value'] ?? '') !== '' ? ': '.$t['value'] : '' }}</x-ui.badge>@endforeach</dd>
                        </div>
                    @endif
                    @if ($email->attachments->isNotEmpty())
                        <div>
                            <dt class="text-xs text-muted-foreground">Attachments</dt>
                            @foreach ($email->attachments as $att)
                                <dd class="truncate">
                                    @if ($canRead)
                                        <a href="{{ route('emails.attachment', [$email, $att]) }}" class="link-underline">{{ $att->filename }}</a>
                                    @else
                                        {{ $att->filename }}
                                    @endif
                                    <span class="text-muted-foreground">· {{ $att->size < 1024 ? $att->size.' B' : ($att->size < 1048576 ? round($att->size / 1024, 1).' KB' : round($att->size / 1048576, 1).' MB') }}</span></dd>
                            @endforeach
                        </div>
                    @endif
                    @if ($email->headers)
                        <div>
                            <dt class="text-xs text-muted-foreground">Headers</dt>
                            @foreach ($email->headers as $h => $v)<dd class="break-all font-mono text-xs">{{ $h }}: {{ $v }}</dd>@endforeach
                        </div>
                    @endif
                </dl>
            </x-ui.card>
        </div>
    </div>
</div>
