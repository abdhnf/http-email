<div @if ($pending) wire:poll.5s @endif>
    <a href="{{ route('inbox') }}" wire:navigate class="mb-5 inline-flex items-center gap-1 text-[13px] text-muted pointer-coarse:mb-2 pointer-coarse:min-h-11 hover:text-ink">
        <x-ui.icon name="chevron-left" class="size-3.5" />
        Inbox
    </a>

    <x-ui.page-header :title="$thread->subject ?? '(no subject)'" :description="$thread->mailbox->address">
        <x-slot:actions>
            <x-ui.button variant="secondary" size="sm" wire:click="markUnread">Mark unread</x-ui.button>
            @if ($inTrash || $inArchive)
                <x-ui.button variant="secondary" size="sm" wire:click="restore"><x-ui.icon name="inbox" class="size-4" /> Move to inbox</x-ui.button>
            @endif
            @unless ($inTrash || $inArchive)
                <x-ui.button variant="secondary" size="sm" wire:click="archive"><x-ui.icon name="archive" class="size-4" /> Archive</x-ui.button>
            @endunless
            @unless ($inTrash)
                <x-ui.button variant="danger" size="sm" wire:click="trash"><x-ui.icon name="trash" class="size-4" /> Move to trash</x-ui.button>
            @endunless
        </x-slot:actions>
    </x-ui.page-header>

    @if ($inTrash)
        <p class="mb-4 rounded-card border border-line bg-surface-2 px-5 py-3.5 text-sm">This conversation is in the trash and will be deleted {{ \App\Models\InboundEmail::TRASH_DAYS }} days after it was put there.</p>
    @endif

    <ol class="space-y-4">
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
                    <div class="flex items-start gap-2 px-3 py-2 sm:px-4">
                        <button type="button" wire:click="toggle('{{ $email->id }}')" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="body-{{ $email->id }}"
                                class="min-w-0 flex-1 cursor-pointer rounded-control px-2 py-2 text-left transition-colors hover:bg-surface-2">
                            <span class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                <span class="text-[14px] font-semibold">{{ $name }}</span>
                                @if ($sent)
                                    <span class="text-[13px] text-muted">sent from {{ \App\Support\Address::emailOnly($email->from) }}</span>
                                @elseif ($email->from_name && $email->from_email)
                                    <span class="break-all text-[13px] text-muted">{{ $email->from_email }}</span>
                                @endif
                            </span>
                            @if ($isOpen)
                                <span class="mt-0.5 block break-words text-[13px] text-muted">to {{ implode(', ', $email->to ?? [$sent ? '' : $email->envelope_to]) }}@if ($email->cc), cc {{ implode(', ', $email->cc) }}@endif</span>
                            @else
                                <span class="mt-0.5 block truncate text-[13px] text-muted">{{ $sent ? Str::limit(trim((string) $email->text), 160) : $email->snippet }}</span>
                            @endif
                        </button>
                        <div class="flex shrink-0 items-center gap-1 pt-1.5">
                            @if ($sent)<x-ui.status :status="$email->status" />@endif
                            <span class="hidden whitespace-nowrap px-1 text-[12.5px] text-muted sm:inline" title="{{ $at }} UTC">{{ $at->format('j M Y, H:i') }}</span>
                            @unless ($sent)
                                <button type="button" wire:click="toggleStar('{{ $email->id }}')" aria-pressed="{{ $email->is_starred ? 'true' : 'false' }}" aria-label="{{ $email->is_starred ? 'Remove star' : 'Star this message' }}"
                                        @class(['grid size-9 pointer-coarse:size-11 cursor-pointer place-items-center rounded-control transition-colors hover:bg-surface-2 hover:text-warn', 'text-warn' => $email->is_starred, 'text-muted' => ! $email->is_starred])>
                                    <x-ui.icon name="star" :class="'size-[18px] shrink-0'.($email->is_starred ? ' fill-current' : '')" />
                                </button>
                            @endunless
                        </div>
                    </div>

                    @if ($isOpen)
                        <div id="body-{{ $email->id }}" class="border-t border-line">
                            <p class="px-5 pt-3 text-[12.5px] text-muted sm:hidden">{{ $at->format('j M Y, H:i') }} UTC</p>

                            @if ($sent)
                                @if ($email->failed_reason && $email->status !== 'sent')
                                    <p class="mx-5 mt-4 rounded-xl border border-bad/25 bg-bad-soft px-4 py-3 text-[13px] text-bad">{{ $email->failed_reason }}</p>
                                @endif
                                @if ($email->html)
                                    <x-email-body :email="$email" height="h-[360px] sm:h-[480px]" />
                                @else
                                    <div class="whitespace-pre-wrap break-words px-5 py-4 text-[14px] leading-relaxed">{{ $email->text }}</div>
                                @endif
                            @else
                                @if ($email->failedDmarc())
                                    <p class="mx-5 mt-4 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
                                        <strong class="font-semibold">Be careful with this email.</strong>
                                        It failed the sender check (DMARC), so it may not come from {{ $email->from_email ?? 'the address it shows' }}.
                                    </p>
                                @endif
                                @if ($email->status === 'failed')
                                    <p class="px-5 py-4 text-[14px]">This email could not be read here. Download the original and open it in a mail program.</p>
                                @elseif ($email->html)
                                    @if (! in_array($email->id, $images, true) && \App\Inbound\SafeHtml::hasRemoteImages($email->html))
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 py-3 text-[13px] text-muted">
                                            <span>Remote images are blocked, so the sender cannot see that you opened this.</span>
                                            <x-ui.button variant="secondary" size="sm" wire:click="showImages('{{ $email->id }}')">Show images</x-ui.button>
                                        </div>
                                    @endif
                                    <x-email-body wire:key="b-{{ $email->id }}-{{ in_array($email->id, $images, true) ? 'img' : 'safe' }}" :html="$email->html" :text="$email->text"
                                                  :srcdoc="\App\Inbound\SafeHtml::document($email, in_array($email->id, $images, true))" height="h-[420px] sm:h-[560px]" />
                                @else
                                    <div class="whitespace-pre-wrap break-words px-5 py-4 text-[14px] leading-relaxed">{{ $email->text ?? 'This email has no text.' }}</div>
                                @endif
                            @endif

                            @if ($email->attachments->isNotEmpty())
                                <div class="border-t border-line px-5 py-4">
                                    <p class="mb-2 text-[13px] font-medium">Attachments</p>
                                    <ul class="flex flex-wrap gap-2">
                                        @foreach ($email->attachments as $attachment)
                                            <li class="max-w-full">
                                                @if ($sent)
                                                    <span class="inline-flex max-w-full items-center gap-2 rounded-control border border-line px-3 py-2 text-[13px]">
                                                        <x-ui.icon name="paperclip" class="size-4 text-muted" /><span class="truncate">{{ $attachment->filename }}</span>
                                                        <span class="shrink-0 text-muted">{{ Number::fileSize($attachment->size) }}</span>
                                                    </span>
                                                @else
                                                    <a href="{{ route('inbox.attachment', [$email->id, $attachment->id]) }}" class="inline-flex max-w-full items-center gap-2 rounded-control border border-line px-3 py-2 text-[13px] transition-colors hover:bg-surface-2">
                                                        <x-ui.icon name="download" class="size-4 text-muted" /><span class="truncate">{{ $attachment->filename }}</span>
                                                        <span class="shrink-0 text-muted">{{ Number::fileSize($attachment->size) }}</span>
                                                    </a>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            @unless ($sent)
                                <div class="flex flex-wrap gap-2 border-t border-line bg-canvas/60 px-5 py-3">
                                    @if ($canReply)
                                        <x-ui.button size="sm" wire:click="compose('{{ $email->id }}', 'reply')"><x-ui.icon name="reply" class="size-4" /> Reply</x-ui.button>
                                        @if (count($email->to ?? []) + count($email->cc ?? []) > 1)
                                            <x-ui.button size="sm" variant="secondary" wire:click="compose('{{ $email->id }}', 'reply_all')">Reply all</x-ui.button>
                                        @endif
                                        <x-ui.button size="sm" variant="secondary" wire:click="compose('{{ $email->id }}', 'forward')"><x-ui.icon name="forward" class="size-4" /> Forward</x-ui.button>
                                    @endif
                                    <a href="{{ route('inbox.eml', $email->id) }}" class="inline-flex h-8 pointer-coarse:h-11 items-center gap-1.5 rounded-control px-3 text-[13px] font-medium text-muted transition-colors hover:bg-surface-2 hover:text-ink sm:ml-auto"><x-ui.icon name="download" class="size-4" /> Original (.eml)</a>
                                </div>
                            @endunless
                        </div>
                    @endif
                </x-ui.card>
            </li>
        @endforeach
    </ol>

    @if (! $canReply)
        <p class="mt-4 text-[13px] text-muted">You can read this mailbox but not answer from it.</p>
    @endif

    @if ($composeFor)
        <form wire:submit="send" wire:key="compose-{{ $composeFor }}-{{ $composeMode }}" class="mt-4" x-data x-init="$nextTick(() => { $el.scrollIntoView({ block: 'nearest' }); $el.querySelector('{{ $composeMode === 'forward' ? '#r-to' : '#r-body' }}')?.focus() })">
            <x-ui.card>
                <h2 class="text-[15px] font-semibold">{{ ['reply' => 'Reply', 'reply_all' => 'Reply to everyone', 'forward' => 'Forward'][$composeMode] }}</h2>
                <p class="mt-1 text-[13px] text-muted">From {{ $thread->mailbox->sender() }}</p>

                <div class="mt-4 space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="r-to" class="form-label">To</label>
                            <input id="r-to" wire:model="to" class="form-control" autocomplete="off" placeholder="Separate addresses with a comma">
                            @error('to') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="r-cc" class="form-label">Cc</label>
                            <input id="r-cc" wire:model="cc" class="form-control" autocomplete="off">
                            @error('cc') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label for="r-subject" class="form-label">Subject</label>
                        <input id="r-subject" wire:model="subject" class="form-control" autocomplete="off">
                        @error('subject') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="r-body" class="form-label">Message</label>
                        <textarea id="r-body" wire:model="body" rows="8" class="form-control leading-relaxed"></textarea>
                        @error('body') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    @if ($composeMode === 'forward')
                        <p class="text-[13px] text-muted">The original message and its attachments are added below your text.</p>
                    @else
                        <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="checkbox" wire:model="quote" class="form-check-input"> Include the original message</label>
                    @endif
                </div>

                <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-line pt-4">
                    <x-ui.button variant="secondary" wire:click="discard">Discard</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="send"><x-ui.icon name="send" class="size-4" /> {{ $composeMode === 'forward' ? 'Forward email' : 'Send reply' }}</x-ui.button>
                </div>
            </x-ui.card>
        </form>
    @endif
</div>
