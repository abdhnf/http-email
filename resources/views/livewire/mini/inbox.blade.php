<div wire:poll.30s.visible @class(['mini-split' => ! $aside && $mailboxes->isNotEmpty()])>
    @unless ($aside)<h1 class="sr-only">Inbox</h1>@endunless
    @if ($mailboxes->isEmpty())
        <x-ui.member-notices :notices="$notices" class="mb-3" />
        <x-ui.empty title="You are not in any mailbox yet" description="Mail is only visible to the members of a mailbox. That includes owners. {{ $managesMailboxes ? 'You can add yourself under Mailboxes.' : 'Somebody who manages mailboxes can add you.' }}" />
        @if ($managesMailboxes)
            <x-ui.button size="lg" variant="secondary" class="w-full" :href="route('mini.mailboxes')">Open Mailboxes</x-ui.button>
        @endif
    @else
    <div class="min-w-0">
        @unless ($aside)<x-ui.member-notices :notices="$notices" class="mb-3" />@endunless
        <div class="space-y-3">
            <div class="flex flex-col gap-2 min-[560px]:max-lg:flex-row">
                @if ($mailboxes->count() > 1)
                    <x-ui.select id="m-mailbox" wire:model.live="mailbox" label="Mailbox" class="min-w-0 flex-1"
                                 :options="['' => 'All my mailboxes'] + $mailboxes->mapWithKeys(fn ($m) => [$m->id => $m->address.($m->is_active ? '' : ' (inactive)')])->all()" />
                @endif
                <div class="flex min-w-0 flex-1 gap-2">
                <div class="relative min-w-0 flex-1">
                    <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input wire:model.live.debounce.400ms="search" type="search" class="ui-field pl-9" placeholder="Search {{ $current === 'sent' ? 'recipient' : 'sender' }}, subject or text" aria-label="Search mail">
                </div>
                @if ($managesMailboxes)
                    <x-ui.button variant="secondary" class="h-auto! w-11 shrink-0 px-0!" :href="route('mini.mailboxes')" aria-label="Manage mailboxes" data-tip="Manage mailboxes"><x-ui.icon name="users" /></x-ui.button>
                @endif
                </div>
            </div>
            <x-ui.segmented class="w-full *:flex-auto max-[380px]:*:px-1.5!" role="group" aria-label="Folder">
                @foreach (\App\Models\MailThread::FOLDERS as $value => $label)
                    <button type="button" wire:click="$set('folder', '{{ $value }}')" @if ($current === $value) aria-current="true" @endif @class(['is-active' => $current === $value])>
                        {{ $label }}
                        @if ($value === 'inbox' && $unread)
                            <span class="rounded-full bg-primary px-1.5 text-xs tabular-nums text-primary-foreground">{{ $unread > 99 ? '99+' : $unread }}<span class="sr-only"> unread</span></span>
                        @endif
                    </button>
                @endforeach
            </x-ui.segmented>
            @if ($canCompose)
                <x-ui.button size="lg" class="mini-main w-full" x-data="miniMain" wire:key="main-new" :href="route('mini.compose', array_filter(['mailbox' => $mailbox]))">New email</x-ui.button>
            @endif
        </div>

        {{-- The folder goes along, for the list beside the conversation on a wide screen. --}}
        @php $place = array_filter(['folder' => $current === 'inbox' ? null : $current, 'mailbox' => $mailbox, 'search' => $search, 'page' => $threads->currentPage() > 1 ? $threads->currentPage() : null]); @endphp
        @if ($threads->isEmpty())
            <x-ui.empty :title="$search !== '' ? 'No mail matches your search' : ['inbox' => 'Nothing in the inbox', 'starred' => 'No starred mail', 'sent' => 'Nothing sent yet', 'archive' => 'The archive is empty', 'trash' => 'The trash is empty'][$current]"
                        :description="$search !== '' ? 'Try another word, or look in a different folder.' : null" />
        @else
            <ul class="mini-list mt-3 divide-y divide-border">
                @foreach ($threads as $thread)
                    @php
                        $sent = $current === 'sent' ? $thread->sentEmails->last() : null;
                        $last = $thread->inboundEmails->last();
                        $isUnread = $thread->inboundEmails->contains(fn ($e) => ! $e->is_read);
                        $total = $thread->inboundEmails->count() + $thread->sent_emails_count;
                    @endphp
                    <li wire:key="t-{{ $thread->id }}">
                        <a href="{{ route('mini.thread', ['thread' => $thread->uuid] + $place) }}" wire:navigate class="block px-4 py-3 transition-colors hover:bg-accent active:bg-accent">
                            <span class="flex min-w-0 items-baseline gap-2">
                                <span @class(['truncate', 'text-muted-foreground' => ! $isUnread])>{{ $sent ? 'To '.$sent->recipientLabel() : $last->senderLabel() }}</span>
                                @if ($total > 1)<span class="shrink-0 text-xs tabular-nums text-muted-foreground">{{ $total }}<span class="sr-only"> messages</span></span>@endif
                                <span class="ml-auto shrink-0 text-sm text-muted-foreground">{{ ($sent ? $sent->created_at : $thread->last_message_at)->diffForHumans(short: true) }}</span>
                            </span>
                            <span class="mt-0.5 flex min-w-0 items-center gap-2">
                                @if ($isUnread)<span class="size-2 shrink-0 rounded-full bg-primary"></span><span class="sr-only">Unread</span>@endif
                                <span @class(['truncate', 'text-muted-foreground' => ! $isUnread])>{{ $thread->subject ?? ($last?->status === 'failed' ? 'This email could not be read' : '(no subject)') }}</span>
                                @if (($sent ? $thread->sentEmails : $thread->inboundEmails)->sum('attachments_count'))<x-ui.icon name="paperclip" class="size-4 shrink-0 text-muted-foreground" /><span class="sr-only">Has attachments</span>@endif
                                @if ($thread->inboundEmails->contains(fn ($e) => $e->is_starred))<x-ui.icon name="star" class="ml-auto size-4 shrink-0 fill-current text-warn" /><span class="sr-only">Starred</span>@endif
                            </span>
                            <span class="block truncate text-sm text-muted-foreground">{{ $sent ? Str::squish((string) $sent->text) : $last->snippet }}</span>
                            @if ($sent && $sent->status !== 'sent')<span class="mt-1 block"><x-ui.status :status="$sent->status" /></span>@endif
                            @if ($mailboxes->count() > 1 && $mailbox === '')<span class="mt-0.5 block truncate text-xs text-muted-foreground">{{ $sent ? 'from' : 'to' }} {{ $thread->mailbox->address }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $threads->links() }}</div>
        @endif
    </div>
    @unless ($aside)
        <p class="mini-rest text-muted-foreground">Choose a conversation to read it here.</p>
    @endunless
    @endif
</div>
