<div wire:poll.30s.visible>
    <x-ui.page-header eyebrow="Inbox" title="Inbox" description="Mail received for the mailboxes you belong to.">
        <x-slot:actions>
            @can('manage_mailboxes')
                <x-ui.button variant="secondary" :href="route('mailboxes')"><x-ui.icon name="at" class="size-4" /> Mailboxes</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if ($mailboxes->isEmpty())
        <x-ui.card :padding="false">
            <x-ui.empty title="You are not in any mailbox yet" description="Mail is only visible to the members of a mailbox. That includes owners.">
                @can('manage_mailboxes')
                    <x-ui.button :href="route('mailboxes')">Set up a mailbox</x-ui.button>
                @else
                    <p class="text-[13px] text-muted">Ask someone who manages mailboxes to add you.</p>
                @endcan
            </x-ui.empty>
        </x-ui.card>
    @else
        {{-- Folders --}}
        <div class="-mx-4 mb-4 flex gap-1 overflow-x-auto border-b border-line px-4 [scrollbar-width:none] sm:mx-0 sm:px-0 [&::-webkit-scrollbar]:hidden">
            @foreach (\App\Models\MailThread::FOLDERS as $value => $label)
                <button type="button" wire:click="$set('folder', '{{ $value }}')" @if ($current === $value) aria-current="true" @endif @class([
                    '-mb-px flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-[13.5px] transition-colors',
                    'border-accent font-medium text-ink' => $current === $value,
                    'border-transparent text-muted hover:text-ink' => $current !== $value,
                ])>
                    {{ $label }}
                    @if ($value === 'inbox' && $unread)
                        <span class="rounded-full bg-accent px-1.5 text-[11px] font-medium tabular-nums text-white">{{ number_format($unread) }}<span class="sr-only"> unread</span></span>
                    @endif
                </button>
            @endforeach
        </div>

        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
            <div class="relative sm:w-80">
                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-subtle" />
                <input wire:model.live.debounce.400ms="search" type="search" class="field pl-9" placeholder="Search sender, subject or text" aria-label="Search mail">
            </div>
            @if ($mailboxes->count() > 1)
                <select wire:model.live="mailbox" class="field sm:w-72" aria-label="Mailbox">
                    <option value="">All my mailboxes</option>
                    @foreach ($mailboxes as $m)<option value="{{ $m->id }}">{{ $m->address }}{{ $m->is_active ? '' : ' (inactive)' }}</option>@endforeach
                </select>
            @endif
            <span class="text-[13px] text-muted sm:ml-auto">{{ number_format($threads->total()) }} {{ Str::plural('conversation', $threads->total()) }}</span>
        </div>

        @if ($processing)
            <p class="mb-4 text-[13px] text-muted" role="status">{{ $processing }} new {{ Str::plural('email', $processing) }} received, being processed.</p>
        @endif

        <x-ui.card :padding="false" class="overflow-hidden">
            @if ($threads->isEmpty())
                <x-ui.empty :title="$search !== '' ? 'No mail matches your search' : ['inbox' => 'Nothing in the inbox', 'starred' => 'No starred mail', 'archive' => 'The archive is empty', 'trash' => 'The trash is empty'][$current]"
                            :description="$search !== '' ? 'Try another word, or look in a different folder.' : ($current === 'trash' ? 'Mail stays here for '.\App\Models\InboundEmail::TRASH_DAYS.' days before it is deleted.' : null)" />
            @else
                <ul class="divide-y divide-line">
                    @foreach ($threads as $thread)
                        @php
                            $last = $thread->inboundEmails->last();
                            $isUnread = $thread->inboundEmails->contains(fn ($e) => ! $e->is_read);
                            $isStarred = $thread->inboundEmails->contains(fn ($e) => $e->is_starred);
                            $total = $thread->inboundEmails->count() + $thread->sent_emails_count;
                        @endphp
                        <li wire:key="t-{{ $thread->id }}" class="flex items-stretch transition-colors hover:bg-surface-2/60">
                            <button type="button" wire:click="toggleStar({{ $thread->id }})" aria-pressed="{{ $isStarred ? 'true' : 'false' }}"
                                    aria-label="{{ $isStarred ? 'Remove star' : 'Star' }}: {{ $thread->subject ?? 'no subject' }}"
                                    @class(['grid w-12 shrink-0 cursor-pointer place-items-center transition-colors hover:text-warn', 'text-warn' => $isStarred, 'text-subtle' => ! $isStarred])>
                                <x-ui.icon name="star" :class="'size-[18px] shrink-0'.($isStarred ? ' fill-current' : '')" />
                            </button>
                            <a href="{{ route('inbox.show', $thread) }}" wire:navigate class="grid min-w-0 flex-1 gap-x-4 gap-y-0.5 py-3.5 pr-4 md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] md:items-baseline md:pr-6">
                                <span class="flex min-w-0 items-baseline gap-2">
                                    <span @class(['truncate text-[14px]', 'font-semibold' => $isUnread, 'text-muted' => ! $isUnread])>{{ $last->senderLabel() }}</span>
                                    @if ($total > 1)<span class="shrink-0 text-[12px] tabular-nums text-muted">{{ $total }}<span class="sr-only"> messages</span></span>@endif
                                    <span class="ml-auto shrink-0 text-[12px] text-muted md:hidden">{{ $thread->last_message_at->diffForHumans(short: true) }}</span>
                                </span>
                                <span class="min-w-0">
                                    <span class="flex min-w-0 items-baseline gap-2 text-[14px]">
                                        @if ($isUnread)<span class="size-2 shrink-0 self-center rounded-full bg-accent"></span><span class="sr-only">Unread</span>@endif
                                        <span @class(['truncate', 'font-semibold' => $isUnread])>{{ $thread->subject ?? ($last->status === 'failed' ? 'This email could not be read' : '(no subject)') }}</span>
                                        @if ($thread->inboundEmails->sum('attachments_count'))<x-ui.icon name="paperclip" class="size-3.5 shrink-0 self-center text-subtle" />@endif
                                    </span>
                                    <span class="block truncate text-[13px] text-muted">{{ $last->snippet }}</span>
                                    @if ($mailboxes->count() > 1 && $mailbox === '')<span class="block truncate text-[12px] text-muted">to {{ $thread->mailbox->address }}</span>@endif
                                </span>
                                <span class="hidden whitespace-nowrap text-[13px] text-muted md:block" title="{{ $thread->last_message_at }} UTC">{{ $thread->last_message_at->diffForHumans(short: true) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <div class="mt-4">{{ $threads->links() }}</div>
    @endif
</div>
