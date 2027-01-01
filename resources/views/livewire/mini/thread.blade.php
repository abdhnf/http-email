<div x-data="miniThread" data-mini-back="{{ route('mini.inbox') }}" @if (! $composeFor) @if ($pending) wire:poll.5s.visible @else wire:poll.30s.visible @endif @endif>
@if ($composeFor)
    <form wire:submit="send" wire:key="compose-{{ $composeFor }}-{{ $composeMode }}" x-data="miniComposer">
        <h1 class="text-xl leading-tight">{{ ['reply' => 'Reply', 'reply_all' => 'Reply to everyone', 'forward' => 'Forward'][$composeMode] }}</h1>
        <p class="mt-1 break-words text-sm text-muted-foreground">From {{ $thread->mailbox->sender() }}</p>

        <div class="mt-4 space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="m-to" class="ui-label">To</label>
                    <input id="m-to" wire:model="to" @invalid('to') class="ui-field" inputmode="email" autocapitalize="none" autocomplete="off" spellcheck="false" placeholder="Separate addresses with a comma">
                    <x-ui.error for="to" />
                </div>
                <div>
                    <label for="m-cc" class="ui-label">Cc</label>
                    <input id="m-cc" wire:model="cc" @invalid('cc') class="ui-field" inputmode="email" autocapitalize="none" autocomplete="off" spellcheck="false">
                    <x-ui.error for="cc" />
                </div>
            </div>
            <div>
                <label for="m-subject" class="ui-label">Subject</label>
                <input id="m-subject" wire:model="subject" @invalid('subject') class="ui-field" autocomplete="off">
                <x-ui.error for="subject" />
            </div>
            <div>
                <x-ui.editor id="m-body" model="body" label="Message" hide-label :source="false" placeholder="Write your message" height="12rem" :autofocus="$composeMode !== 'forward'" />
                <x-ui.error for="body" />
            </div>
            <x-ui.attachments :files="$files" :max-file="$this::maxAttachmentFileBytes()" :max-total="$this::maxAttachmentBytes()" />
            @if ($composeMode === 'forward')
                <p class="text-sm text-muted-foreground">The original message and its attachments are added below your text.</p>
            @else
                <label class="flex min-h-11 cursor-pointer items-center gap-2"><input type="checkbox" wire:model="quote" class="ui-check"> Include the original message</label>
            @endif
        </div>

        <div class="mt-4 space-y-2">
            <x-ui.button type="submit" size="lg" class="mini-main w-full" x-data="miniMain" wire:loading.attr="disabled" wire:target="send">{{ $composeMode === 'forward' ? 'Forward email' : 'Send reply' }}</x-ui.button>
            <x-ui.button size="lg" variant="secondary" class="w-full" x-on:click="discard" data-mini-discard>Discard</x-ui.button>
        </div>
    </form>
@else
    @php $latest = $messages->where('sent', false)->last()['email'] ?? null; @endphp
    {{-- Telegram shows its own back button; this one is for versions without it. --}}
    <a href="{{ route('mini.inbox') }}" wire:navigate class="mb-2 inline-flex min-h-11 items-center gap-1 text-muted-foreground hover:text-foreground in-[.has-tg-back]:hidden">
        <x-ui.icon name="chevron-left" class="size-4" /> Inbox
    </a>

    <h1 class="break-words text-xl leading-tight">{{ $thread->subject ?? '(no subject)' }}</h1>
    <p class="mt-1 break-all text-sm text-muted-foreground">{{ $thread->mailbox->address }}</p>

    <div class="mt-3 flex gap-2 *:flex-1" role="group" aria-label="Conversation">
        @if ($inTrash || $inArchive)
            <x-ui.button variant="secondary" wire:click="restore"><x-ui.icon name="inbox" /> To inbox</x-ui.button>
        @else
            <x-ui.button variant="secondary" wire:click="archive"><x-ui.icon name="archive" /> Archive</x-ui.button>
        @endif
        @unless ($inTrash)
            <x-ui.button variant="secondary" wire:click="trash"><x-ui.icon name="trash" /> Trash</x-ui.button>
        @endunless
        <x-ui.button variant="secondary" wire:click="markUnread"><x-ui.icon name="mail" /> Unread</x-ui.button>
    </div>
    @if ($inTrash)
        <p class="ui-alert mt-3 bg-muted">This conversation is in the trash and will be deleted {{ \App\Models\InboundEmail::TRASH_DAYS }} days after it was put there.</p>
    @endif

    <ol class="mt-4 space-y-3">
        @foreach ($messages as $message)
            @php
                $email = $message['email'];
                $sent = $message['sent'];
                $isOpen = in_array($email->id, $open, true);
                $at = $sent ? $email->created_at : $email->received_at;
                $name = $sent ? ($email->sentBy?->name ?? $thread->mailbox->address) : $email->senderLabel();
            @endphp
            <li wire:key="m-{{ $email->id }}">
                <x-ui.card :padding="false" class="overflow-hidden">
                    <div class="flex items-start">
                    <button type="button" wire:click="toggle('{{ $email->id }}')" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" @if ($isOpen) aria-controls="body-{{ $email->id }}" @endif
                            class="block min-h-11 min-w-0 flex-1 cursor-pointer py-3 pl-4 pr-2 text-left transition-colors hover:bg-accent">
                        <span class="flex items-baseline gap-2">
                            @if (! $sent && ! $email->is_read)<span class="size-2 shrink-0 self-center rounded-full bg-primary"></span><span class="sr-only">Unread</span>@endif
                            <span class="min-w-0 break-words">{{ $name }}</span>
                            <span class="ml-auto shrink-0 text-sm text-muted-foreground">{{ $at->format($at->isCurrentYear() ? 'j M, H:i' : 'j M Y, H:i') }}</span>
                        </span>
                        @if ($isOpen)
                            <span class="mt-0.5 block break-words text-sm text-muted-foreground">
                                @if ($sent)sent from {{ \App\Support\Address::emailOnly($email->from) }}@elseif ($email->from_name && $email->from_email){{ $email->from_email }}@endif
                                <span class="block">to {{ implode(', ', $email->to ?? [$sent ? '' : $email->envelope_to]) }}@if ($email->cc), cc {{ implode(', ', $email->cc) }}@endif</span>
                            </span>
                        @else
                            <span class="mt-0.5 block truncate text-sm text-muted-foreground">{{ $sent ? Str::limit(trim((string) $email->text), 160) : $email->snippet }}</span>
                        @endif
                        @if ($sent)<span class="mt-1.5 block"><x-ui.status :status="$email->status" /></span>@endif
                    </button>
                    @unless ($sent)
                        <button type="button" wire:click="toggleStar('{{ $email->id }}')" aria-pressed="{{ $email->is_starred ? 'true' : 'false' }}" aria-label="{{ $email->is_starred ? 'Remove star' : 'Star this message' }}"
                                @class(['ui-icon-btn mr-1 mt-0.5 size-11 shrink-0 hover:text-warn!', 'text-warn!' => $email->is_starred])>
                            <x-ui.icon name="star" :class="'size-4 shrink-0'.($email->is_starred ? ' fill-current' : '')" />
                        </button>
                    @endunless
                    </div>

                    @if ($isOpen)
                        <div id="body-{{ $email->id }}" class="border-t border-border">
                            @if ($sent && $email->failed_reason && $email->status !== 'sent')
                                <p class="ui-alert mx-4 mt-3 bg-bad-soft text-bad">{{ $email->failed_reason }}</p>
                            @elseif (! $sent && $email->failedDmarc())
                                <p class="ui-alert mx-4 mt-3 bg-warn-soft text-warn">
                                    <strong class="block">Be careful with this email.</strong>
                                    It failed the sender check (DMARC), so it may not come from {{ $email->from_email ?? 'the address it shows' }}.
                                </p>
                            @endif

                            @if (! $sent && $email->status === 'failed')
                                <p class="px-4 py-4">This email could not be read here. Open it in mailroute to download the original.</p>
                            @elseif ($email->html)
                                @php $images = in_array($email->id, $this->images, true); @endphp
                                @if (! $sent && ! $images && \App\Inbound\SafeHtml::hasRemoteImages($email->html))
                                    <div class="px-4 py-3 text-sm text-muted-foreground">
                                        <p>Remote images are blocked, so the sender cannot see that you opened this.</p>
                                        <x-ui.button variant="secondary" size="sm" class="mt-2" wire:click="showImages('{{ $email->id }}')">Show images</x-ui.button>
                                    </div>
                                @endif
                                {{-- No scripts and no access to this page, as in the dashboard. --}}
                                <iframe wire:key="b-{{ $email->id }}-{{ $images ? 'img' : 'safe' }}" srcdoc="{{ $sent ? $email->html : \App\Inbound\SafeHtml::document($email, $images) }}"
                                        sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" class="mini-body" title="Email from {{ $name }}"></iframe>
                            @else
                                <div class="whitespace-pre-wrap break-words px-4 py-4">{{ $email->text ?? 'This email has no text.' }}</div>
                            @endif

                            @if ($email->attachments->isNotEmpty())
                                <ul class="space-y-2 border-t border-border px-4 py-3" aria-label="Attachments">
                                    @foreach ($email->attachments as $attachment)
                                        <li>
                                            @if ($sent)
                                                <span class="flex min-h-11 items-center gap-2 rounded-md border border-border px-3 text-sm">
                                                    <x-ui.icon name="paperclip" class="size-4 shrink-0 text-muted-foreground" /><span class="truncate">{{ $attachment->filename }}</span>
                                                    <span class="ml-auto shrink-0 text-muted-foreground">{{ Number::fileSize($attachment->size) }}</span>
                                                </span>
                                            @else
                                                <button type="button" x-on:click="download('{{ $email->id }}', {{ $attachment->id }}, @js($attachment->filename))"
                                                        class="flex min-h-11 w-full cursor-pointer items-center gap-2 rounded-md border border-border px-3 text-left text-sm transition-colors hover:bg-accent">
                                                    <x-ui.icon name="download" class="size-4 shrink-0 text-muted-foreground" /><span class="sr-only">Download</span><span class="truncate">{{ $attachment->filename }}</span>
                                                    <span class="ml-auto shrink-0 text-muted-foreground">{{ Number::fileSize($attachment->size) }}</span>
                                                </button>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if (! $sent && $canReply)
                                <div class="flex flex-wrap gap-2 border-t border-border px-4 py-3">
                                    {{-- The newest message is answered with the main button. --}}
                                    @unless ($email->is($latest))
                                        <x-ui.button variant="secondary" wire:click="compose('{{ $email->id }}', 'reply')"><x-ui.icon name="reply" /> Reply</x-ui.button>
                                    @endunless
                                    @if (count($email->to ?? []) + count($email->cc ?? []) > 1)
                                        <x-ui.button variant="secondary" wire:click="compose('{{ $email->id }}', 'reply_all')">Reply all</x-ui.button>
                                    @endif
                                    <x-ui.button variant="secondary" wire:click="compose('{{ $email->id }}', 'forward')"><x-ui.icon name="forward" /> Forward</x-ui.button>
                                </div>
                            @endif
                        </div>
                    @endif
                </x-ui.card>
            </li>
        @endforeach
    </ol>
    <p class="mt-4 text-sm text-muted-foreground">Times are in {{ config('app.timezone') }}.{{ $canReply ? '' : ' You can read this mailbox but not answer from it.' }}</p>
    @if ($canReply && $latest)
        <x-ui.button size="lg" class="mini-main mt-4 w-full" x-data="miniMain" wire:key="main-reply" wire:click="compose('{{ $latest->id }}', 'reply')" wire:loading.attr="disabled" wire:target="compose">Reply</x-ui.button>
    @endif
@endif
</div>
