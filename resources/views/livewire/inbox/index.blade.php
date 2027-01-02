<div wire:poll.30s.visible>
    <x-ui.page-header title="Inbox" description="Mail of the mailboxes you belong to.">
        <x-slot:actions>
            @if (\App\Events\InboxMailReceived::enabled())
                {{-- Browsers only ask after a click, and only while nothing was decided yet. --}}
                <div x-data="{ ask: window.Notification?.permission === 'default' }" x-show="ask" x-cloak>
                    <x-ui.button variant="secondary" x-on:click="Notification.requestPermission().then((answer) => { ask = answer === 'default'; if (answer === 'granted') $dispatch('toast', { message: 'New mail is announced while this tab is in the background' }) })">Turn on desktop notifications</x-ui.button>
                </div>
            @endif
            @if ($canCompose)
                <x-ui.button :href="route('inbox.compose', array_filter(['mailbox' => $mailbox]))"><x-ui.icon name="send" /> New email</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.member-notices :notices="$notices" class="mb-4" />

    @if ($mailboxes->isEmpty())
        <x-ui.card :padding="false">
            <x-ui.empty title="You are not in any mailbox yet" description="Mail is only visible to the members of a mailbox. That includes owners.">
                @can('manage_mailboxes')
                    <x-ui.button :href="route('mailboxes')">Set up a mailbox</x-ui.button>
                @else
                    <p class="text-sm text-muted-foreground">Ask someone who manages mailboxes to add you.</p>
                @endcan
            </x-ui.empty>
        </x-ui.card>
    @else
        {{-- Folders --}}
        <x-ui.segmented ground class="mb-4" role="group" aria-label="Filter">
            @foreach (\App\Models\MailThread::FOLDERS as $value => $label)
                <button type="button" wire:click="$set('folder', '{{ $value }}')" @if ($current === $value) aria-current="true" @endif @class(['is-active' => $current === $value])>
                    {{ $label }}
                    @if ($value === 'inbox' && $unread)
                        <span class="rounded-full bg-primary px-1.5 text-xs tabular-nums text-primary-foreground">{{ number_format($unread) }}<span class="sr-only"> unread</span></span>
                    @endif
                </button>
            @endforeach
        </x-ui.segmented>

        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
            <div class="relative sm:w-80">
                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                <input wire:model.live.debounce.400ms="search" type="search" class="ui-field pl-9" placeholder="Search {{ $current === 'sent' ? 'recipient' : 'sender' }}, subject or text" aria-label="Search mail">
            </div>
            @if ($mailboxes->count() > 1)
                <x-ui.select id="in-mailbox" wire:model.live="mailbox" label="Mailbox" class="sm:w-72"
                             :options="['' => 'All my mailboxes'] + $mailboxes->mapWithKeys(fn ($m) => [$m->id => $m->address.($m->is_active ? '' : ' (inactive)')])->all()" />
            @endif
            <span class="text-sm text-muted-foreground sm:ml-auto">{{ number_format($threads->total()) }} {{ Str::plural('conversation', $threads->total()) }}</span>
        </div>

        @if ($processing)
            <p class="mb-4 text-sm text-muted-foreground" role="status">{{ $processing }} new {{ Str::plural('email', $processing) }} received, being processed.</p>
        @endif

        <x-ui.card :padding="false" class="overflow-hidden">
            @if ($threads->isEmpty())
                <x-ui.empty :title="$search !== '' ? 'No mail matches your search' : ['inbox' => 'Nothing in the inbox', 'starred' => 'No starred mail', 'sent' => 'Nothing sent yet', 'archive' => 'The archive is empty', 'trash' => 'The trash is empty'][$current]"
                            :description="$search !== '' ? 'Try another word, or look in a different folder.' : ($current === 'trash' ? 'Mail stays here for '.\App\Models\InboundEmail::TRASH_DAYS.' days before it is deleted.' : null)" />
            @else
                <ul class="divide-y divide-border">
                    @foreach ($threads as $thread)
                        @php
                            $sent = $current === 'sent' ? $thread->sentEmails->last() : null;
                            $last = $thread->inboundEmails->last();
                            $isUnread = $thread->inboundEmails->contains(fn ($e) => ! $e->is_read);
                            $isStarred = $thread->inboundEmails->contains(fn ($e) => $e->is_starred);
                            $total = $thread->inboundEmails->count() + $thread->sent_emails_count;
                            $at = $sent ? $sent->created_at : $thread->last_message_at;
                        @endphp
                        <li wire:key="t-{{ $thread->id }}" class="flex items-stretch transition-colors hover:bg-accent">
                            @if ($last)
                            <button type="button" wire:click="toggleStar({{ $thread->id }})" aria-pressed="{{ $isStarred ? 'true' : 'false' }}"
                                    aria-label="{{ $isStarred ? 'Remove star' : 'Star' }}: {{ $thread->subject ?? 'no subject' }}"
                                    @class(['grid w-12 shrink-0 cursor-pointer place-items-center transition-colors hover:text-warn', 'text-warn' => $isStarred, 'text-muted-foreground' => ! $isStarred])>
                                <x-ui.icon name="star" :class="'size-4 shrink-0'.($isStarred ? ' fill-current' : '')" />
                            </button>
                            @else
                                <span class="w-12 shrink-0"></span>
                            @endif
                            <a href="{{ route('inbox.show', $thread) }}" wire:navigate class="grid min-w-0 flex-1 gap-x-4 gap-y-0.5 py-3.5 pr-4 md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] md:items-baseline md:pr-6">
                                <span class="flex min-w-0 items-baseline gap-2">
                                    <span @class(['truncate text-sm', 'text-muted-foreground' => ! $isUnread])>{{ $sent ? 'To '.$sent->recipientLabel() : $last->senderLabel() }}</span>
                                    @if ($total > 1)<span class="shrink-0 text-xs tabular-nums text-muted-foreground">{{ $total }}<span class="sr-only"> messages</span></span>@endif
                                    <span class="ml-auto shrink-0 text-xs text-muted-foreground md:hidden">{{ $at->diffForHumans(short: true) }}</span>
                                </span>
                                <span class="min-w-0">
                                    <span class="flex min-w-0 items-baseline gap-2 text-sm">
                                        @if ($isUnread)<span class="size-2 shrink-0 self-center rounded-full bg-primary"></span><span class="sr-only">Unread</span>@endif
                                        <span @class(['truncate', 'text-muted-foreground' => ! $isUnread])>{{ $thread->subject ?? ($last?->status === 'failed' ? 'This email could not be read' : '(no subject)') }}</span>
                                        @if (($sent ? $thread->sentEmails : $thread->inboundEmails)->sum('attachments_count'))<x-ui.icon name="paperclip" class="size-3.5 shrink-0 self-center text-muted-foreground" />@endif
                                    </span>
                                    <span class="block truncate text-sm text-muted-foreground">{{ $sent ? Str::squish((string) $sent->text) : $last->snippet }}</span>
                                    @if ($sent && $sent->status !== 'sent')<span class="mt-1 block"><x-ui.status :status="$sent->status" /></span>@endif
                                    @if ($mailboxes->count() > 1 && $mailbox === '')<span class="block truncate text-xs text-muted-foreground">{{ $sent ? 'from' : 'to' }} {{ $thread->mailbox->address }}</span>@endif
                                </span>
                                <span class="hidden whitespace-nowrap text-sm text-muted-foreground md:block" data-tip="{{ \App\Support\Clock::show($at) }}">{{ $at->diffForHumans(short: true) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.card>

        <div class="mt-4">{{ $threads->links() }}</div>
    @endif
</div>
