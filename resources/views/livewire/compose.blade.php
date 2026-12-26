<div>
    <x-ui.page-header title="Send an email" description="Goes through the same queue, routing and failover as the API." />

    <form wire:submit="send" class="grid grid-cols-1 gap-4 2xl:grid-cols-[1fr_1fr]">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <div>
                        <label for="c-from" class="form-label">From</label>
                        <input id="c-from" wire:model="from" @invalid('from') class="form-control" placeholder="Acme <hello@acme.com>">
                        <x-ui.error for="from" />
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="c-to" class="form-label">To</label>
                            <button type="button" wire:click="$toggle('showCopies')" class="mb-1.5 pointer-coarse:mb-0 pointer-coarse:min-h-11 text-[12.5px] text-accent hover:underline">{{ $showCopies ? 'Hide' : 'Cc, Bcc, Reply-To' }}</button>
                        </div>
                        <input id="c-to" wire:model="to" @invalid('to') class="form-control" placeholder="user@example.com, other@example.com">
                        <x-ui.error for="to" />
                    </div>
                    @if ($showCopies)
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label for="c-cc" class="form-label">Cc</label>
                                <input id="c-cc" wire:model="cc" @invalid('cc') class="form-control">
                                <x-ui.error for="cc" />
                            </div>
                            <div>
                                <label for="c-bcc" class="form-label">Bcc</label>
                                <input id="c-bcc" wire:model="bcc" @invalid('bcc') class="form-control">
                                <x-ui.error for="bcc" />
                            </div>
                            <div>
                                <label for="c-reply" class="form-label">Reply-To</label>
                                <input id="c-reply" wire:model="replyTo" @invalid('replyTo') class="form-control">
                                <x-ui.error for="replyTo" />
                            </div>
                        </div>
                    @endif
                    <div>
                        <label for="c-subject" class="form-label">Subject</label>
                        <input id="c-subject" wire:model="subject" @invalid('subject') class="form-control">
                        <x-ui.error for="subject" />
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padding="false">
                <div class="flex items-center justify-between border-b border-line px-5 py-3">
                    <p class="text-[14px] font-semibold">Body</p>
                    <div class="inline-flex rounded-control border border-line p-0.5 text-[12.5px]">
                        @foreach (['html' => 'HTML', 'text' => 'Plain text'] as $v => $l)
                            <button type="button" wire:click="$set('format', '{{ $v }}')" @class(['rounded-md px-2.5 py-1 pointer-coarse:min-h-11', 'bg-accent text-accent-fg' => $format === $v, 'text-muted' => $format !== $v])>{{ $l }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="p-5">
                    @if ($format === 'html')
                        <label for="c-html" class="sr-only">HTML body</label>
                        <textarea id="c-html" wire:model.live.debounce.500ms="html" @invalid('html') rows="14" class="form-control font-mono text-[12.5px] leading-relaxed" spellcheck="false"></textarea>
                        <x-ui.error for="html" />
                        <label for="c-text" class="form-label mt-4">Plain-text version <span class="font-normal text-muted">(optional, improves deliverability)</span></label>
                    @else
                        <label for="c-text" class="sr-only">Plain-text body</label>
                    @endif
                    <textarea id="c-text" wire:model="text" @invalid('text') rows="{{ $format === 'html' ? 4 : 14 }}" class="form-control text-[13.5px] leading-relaxed"></textarea>
                    <x-ui.error for="text" />
                </div>
            </x-ui.card>
        </div>

        <div class="space-y-4">
            <x-ui.card>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="c-tags" class="form-label">Tags</label>
                        <input id="c-tags" wire:model="tags" class="form-control" placeholder="category:welcome">
                    </div>
                    <div>
                        <label for="c-route" class="form-label">Route</label>
                        <select id="c-route" wire:model="route" class="form-select">
                            <option value="">Automatic</option>
                            @foreach ($routes as $r)<option value="{{ $r->name }}">{{ $r->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="c-schedule" class="form-label">Send at</label>
                        <input id="c-schedule" wire:model="scheduleAt" @invalid('scheduleAt') type="datetime-local" class="form-control">
                        <x-ui.error for="scheduleAt" />
                    </div>
                </div>
                <p class="mt-3 text-[12.5px] text-muted">Times are in {{ config('app.timezone') }}. Leave "Send at" empty to send now.</p>
            </x-ui.card>

            <x-ui.card :padding="false" class="overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-5 py-3">
                    <p class="text-[14px] font-semibold">Preview</p>
                    <span class="text-[12px] text-muted">Rendered without scripts</span>
                </div>
                <div class="bg-white">
                    @if ($format === 'html' && trim($html) !== '')
                        <iframe srcdoc="{{ $html }}" sandbox referrerpolicy="no-referrer" class="h-[320px] w-full sm:h-[420px]" title="Preview"></iframe>
                    @else
                        <pre class="h-[320px] overflow-auto sm:h-[420px] whitespace-pre-wrap p-5 text-[13.5px] text-slate-800">{{ $text ?: 'Nothing to preview yet.' }}</pre>
                    @endif
                </div>
            </x-ui.card>

            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" :href="route('emails')">Cancel</x-ui.button>
                <x-ui.button type="submit" size="lg" wire:loading.attr="disabled" wire:target="send">
                    <x-ui.icon name="send" class="size-4" />
                    <span wire:loading.remove wire:target="send">{{ $scheduleAt ? 'Schedule' : 'Send' }}</span>
                    <span wire:loading wire:target="send">Sending…</span>
                </x-ui.button>
            </div>
        </div>
    </form>
</div>
