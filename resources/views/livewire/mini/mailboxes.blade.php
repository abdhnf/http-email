<div @if ($readsMail) data-mini-back="{{ route('mini.inbox') }}" @endif>
    @if ($readsMail)
        <a href="{{ route('mini.inbox') }}" wire:navigate class="mb-2 inline-flex min-h-11 items-center gap-1 text-muted-foreground hover:text-foreground in-[.has-tg-back]:hidden">
            <x-ui.icon name="chevron-left" class="size-4" /> Inbox
        </a>
    @endif
    <h1 class="text-xl leading-tight">Mailboxes</h1>
    <p class="mt-1 text-sm text-muted-foreground">Choose an address to set who can open it. Only members see its mail.</p>

    @if ($mailboxes->isEmpty())
        <x-ui.empty title="No mailboxes yet" description="Addresses are added in the dashboard, under Mailboxes." />
    @else
        <ul class="mini-list mt-4 divide-y divide-border">
            @foreach ($mailboxes as $mailbox)
                <li wire:key="mb-{{ $mailbox->id }}">
                    <a href="{{ route('mini.members', $mailbox) }}" wire:navigate class="flex min-h-11 items-center gap-3 px-4 py-3 transition-colors hover:bg-accent active:bg-accent">
                        <span class="min-w-0 flex-1">
                            <span class="block break-all">{{ $mailbox->address }}@unless ($mailbox->is_active)<span class="text-muted-foreground"> (inactive)</span>@endunless</span>
                            @if ($mailbox->members->isEmpty())
                                <span class="mt-0.5 block text-sm text-warn">Nobody can read this mailbox yet</span>
                            @else
                                <span class="mt-0.5 block truncate text-sm text-muted-foreground">{{ $mailbox->members->map(fn ($u) => $u->name.($u->pivot->can_reply ? '' : ' (read only)'))->implode(', ') }}</span>
                            @endif
                        </span>
                        <x-ui.icon name="chevron-right" class="size-4 shrink-0 text-muted-foreground" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
