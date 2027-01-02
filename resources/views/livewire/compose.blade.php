@php
    $previewHtml = $format === 'html' && trim($html) !== '' ? $html : null;
    $hasBody = $previewHtml !== null || trim($text) !== '';
@endphp

<div>
    <x-ui.page-header title="Send an email" description="Goes through the same queue as the API, with the routing rules or a provider you choose." />

    <form wire:submit="send" class="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <x-ui.card>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="c-from" class="ui-label">From</label>
                    <input id="c-from" wire:model="from" @invalid('from') class="ui-field" placeholder="Acme <hello@acme.com>">
                    <x-ui.error for="from" />
                </div>
                <div>
                    <div class="flex items-center justify-between gap-3">
                        <label for="c-to" class="ui-label">To</label>
                        <button type="button" wire:click="$toggle('showCopies')" aria-expanded="{{ $showCopies ? 'true' : 'false' }}" class="link-underline mb-1.5 text-muted-foreground pointer-coarse:mb-0 pointer-coarse:min-h-11">{{ $showCopies ? 'Hide Cc, Bcc, Reply-To' : 'Cc, Bcc, Reply-To' }}</button>
                    </div>
                    <input id="c-to" wire:model="to" @invalid('to') class="ui-field" placeholder="user@example.com, other@example.com">
                    <x-ui.error for="to" />
                </div>
                @if ($showCopies)
                    <div class="grid grid-cols-1 gap-4 sm:col-span-2 sm:grid-cols-3">
                        <div>
                            <label for="c-cc" class="ui-label">Cc</label>
                            <input id="c-cc" wire:model="cc" @invalid('cc') class="ui-field">
                            <x-ui.error for="cc" />
                        </div>
                        <div>
                            <label for="c-bcc" class="ui-label">Bcc</label>
                            <input id="c-bcc" wire:model="bcc" @invalid('bcc') class="ui-field">
                            <x-ui.error for="bcc" />
                        </div>
                        <div>
                            <label for="c-reply" class="ui-label">Reply-To</label>
                            <input id="c-reply" wire:model="replyTo" @invalid('replyTo') class="ui-field">
                            <x-ui.error for="replyTo" />
                        </div>
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <label for="c-subject" class="ui-label">Subject</label>
                    <input id="c-subject" wire:model="subject" @invalid('subject') class="ui-field">
                    <x-ui.error for="subject" />
                </div>
            </div>

            <div class="mb-1.5 mt-5 flex items-center justify-between gap-3">
                <h2>Message</h2>
                <x-ui.segmented small role="group" aria-label="Format">
                    @foreach (['html' => 'Formatted', 'text' => 'Plain text'] as $v => $l)
                        <button type="button" wire:click="$set('format', '{{ $v }}')" aria-pressed="{{ $format === $v ? 'true' : 'false' }}">{{ $l }}</button>
                    @endforeach
                </x-ui.segmented>
            </div>
            @if ($format === 'html')
                <x-ui.editor id="c-html" model="html" label="Message" hide-label live placeholder="Write your message" height="20rem" />
                <x-ui.error for="html" />
                <label for="c-text" class="ui-label mt-4">Plain-text version <span class="text-muted-foreground">(optional, improves deliverability)</span></label>
            @else
                <label for="c-text" class="sr-only">Plain-text message</label>
            @endif
            <textarea id="c-text" wire:model="text" @invalid('text') rows="{{ $format === 'html' ? 4 : 16 }}" class="ui-field"></textarea>
            <x-ui.error for="text" />
            <x-ui.attachments class="mt-4" :files="$files" :max-file="$this::maxAttachmentFileBytes()" :max-total="$this::maxAttachmentBytes()" />
        </x-ui.card>

        <div class="flex min-w-0 flex-col gap-4">
            <x-ui.card>
                <h2 class="text-base">Delivery</h2>
                <div class="mt-4 space-y-4">
                    <div>
                        <label for="c-schedule" class="ui-label">Send at</label>
                        <x-ui.date-time id="c-schedule" wire:model="scheduleAt" placeholder="Now" />
                        <x-ui.error for="scheduleAt" />
                        <p class="mt-1.5 text-xs text-muted-foreground">Times are in {{ config('app.timezone') }}, where it is {{ now()->format('H:i') }} now.</p>
                    </div>
                    <div>
                        <label for="c-via" class="ui-label">Send via</label>
                        <x-ui.select id="c-via" wire:model="via" :options="$viaOptions" />
                        <x-ui.error for="via" />
                        <p class="mt-1.5 text-xs text-muted-foreground">A route falls back to other providers when its own fail. A provider you choose is the only one used.</p>
                    </div>
                    <div>
                        <label for="c-tags" class="ui-label">Tags <span class="text-muted-foreground">(optional)</span></label>
                        <input id="c-tags" wire:model="tags" @invalid('tags') class="ui-field" placeholder="category:welcome">
                        <x-ui.error for="tags" />
                    </div>
                </div>
                <div class="mt-5 grid grid-cols-[auto_minmax(0,1fr)] gap-2 border-t border-border pt-4">
                    <x-ui.button variant="secondary" :href="route('emails')">Cancel</x-ui.button>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="send">
                        <x-ui.icon name="send" />
                        <span wire:loading.remove wire:target="send" x-data x-text="$wire.scheduleAt ? 'Schedule email' : 'Send email'">{{ $scheduleAt ? 'Schedule email' : 'Send email' }}</span>
                        <span wire:loading wire:target="send">Sending…</span>
                    </x-ui.button>
                </div>
            </x-ui.card>

            <x-ui.card :padding="false" class="flex flex-col overflow-hidden xl:flex-1">
                <div class="flex items-center justify-between gap-3 border-b border-border px-5 py-3">
                    <h2 class="text-base">Preview</h2>
                    <x-ui.button variant="secondary" size="sm" wire:click="$set('showPreview', true)" :disabled="! $hasBody" class="shrink-0">
                        <x-ui.icon name="expand" class="size-3.5" /> Enlarge
                    </x-ui.button>
                </div>
                @if ($hasBody)
                    <x-email-body wire:key="preview-{{ $previewHtml ? 'html' : 'text' }}" :html="$previewHtml" :text="$text ?: null" height="h-[320px]" fill class="xl:min-h-0 xl:flex-1" />
                @else
                    <p class="px-5 py-10 text-center text-muted-foreground">Write a message to see it here.</p>
                @endif
            </x-ui.card>
        </div>
    </form>

    @if ($showPreview)
        <x-ui.modal title="Preview email" close="$set('showPreview', false)" wide>
            <p class="text-xs text-muted-foreground">Subject</p>
            <p class="text-sm">{{ $subject ?: 'No subject yet' }}</p>
            <div class="mt-3 overflow-hidden rounded-lg border border-border">
                <x-email-body :html="$previewHtml" :text="$text ?: null" height="h-[55vh]" />
            </div>
        </x-ui.modal>
    @endif
</div>
