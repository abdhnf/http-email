<div>
    <x-ui.page-header title="Send an email" description="Goes through the same queue, routing and failover as the API." />

    <form wire:submit="send" class="grid grid-cols-1 gap-4 2xl:grid-cols-[1fr_1fr]">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <div>
                        <label for="c-from" class="ui-label">From</label>
                        <input id="c-from" wire:model="from" @invalid('from') class="ui-field" placeholder="Acme <hello@acme.com>">
                        <x-ui.error for="from" />
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="c-to" class="ui-label">To</label>
                            <button type="button" wire:click="$toggle('showCopies')" class="link-underline mb-1.5 text-muted-foreground pointer-coarse:mb-0 pointer-coarse:min-h-11">{{ $showCopies ? 'Hide' : 'Cc, Bcc, Reply-To' }}</button>
                        </div>
                        <input id="c-to" wire:model="to" @invalid('to') class="ui-field" placeholder="user@example.com, other@example.com">
                        <x-ui.error for="to" />
                    </div>
                    @if ($showCopies)
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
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
                    <div>
                        <label for="c-subject" class="ui-label">Subject</label>
                        <input id="c-subject" wire:model="subject" @invalid('subject') class="ui-field">
                        <x-ui.error for="subject" />
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card>
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="text-base">Message</h2>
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
            </x-ui.card>
        </div>

        <div class="space-y-4">
            <x-ui.card>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="c-tags" class="ui-label">Tags</label>
                        <input id="c-tags" wire:model="tags" class="ui-field" placeholder="category:welcome">
                    </div>
                    <div>
                        <label for="c-route" class="ui-label">Route</label>
                        <select id="c-route" wire:model="route" class="ui-field">
                            <option value="">Automatic</option>
                            @foreach ($routes as $r)<option value="{{ $r->name }}">{{ $r->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="c-schedule" class="ui-label">Send at</label>
                        <input id="c-schedule" wire:model="scheduleAt" @invalid('scheduleAt') type="datetime-local" class="ui-field">
                        <x-ui.error for="scheduleAt" />
                    </div>
                </div>
                <p class="mt-3 text-sm text-muted-foreground">Times are in {{ config('app.timezone') }}. Leave "Send at" empty to send now.</p>
            </x-ui.card>

            <x-ui.card :padding="false" class="overflow-hidden">
                <div class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h2 class="text-base">Preview</h2>
                    <span class="text-xs text-muted-foreground">Rendered without scripts</span>
                </div>
                <div class="bg-white">
                    @if ($format === 'html' && trim($html) !== '')
                        <iframe srcdoc="{{ $html }}" sandbox referrerpolicy="no-referrer" class="h-[320px] w-full sm:h-[420px]" title="Preview"></iframe>
                    @else
                        <pre class="h-[320px] overflow-auto sm:h-[420px] whitespace-pre-wrap p-5 text-sm text-slate-800">{{ $text ?: 'Nothing to preview yet.' }}</pre>
                    @endif
                </div>
            </x-ui.card>

            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" :href="route('emails')">Cancel</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="send">
                    <x-ui.icon name="send" />
                    <span wire:loading.remove wire:target="send">{{ $scheduleAt ? 'Schedule' : 'Send' }}</span>
                    <span wire:loading wire:target="send">Sending…</span>
                </x-ui.button>
            </div>
        </div>
    </form>
</div>
