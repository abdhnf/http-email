<div>
    <x-ui.page-header :title="$template ? 'Edit template' : 'New template'"
        description="Write the subject and body once. Variables are filled in for each contact when a broadcast is sent.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('templates')"><x-ui.icon name="chevron-left" /> Templates</x-ui.button>
            <x-ui.button type="submit" form="tpl-form" wire:loading.attr="disabled" wire:target="save">Save template</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($unknown !== [])
        <div class="mb-4 flex items-start gap-2 ui-alert bg-warn-soft text-warn">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <div>
                <p>Unknown variables</p>
                <p class="mt-0.5">
                    @foreach ($unknown as $u)<span class="mr-1 font-mono">{{ $u }}</span>@endforeach
                    Check the spelling. A variable we cannot find is sent as empty text.
                </p>
            </div>
        </div>
    @endif

    @unless ($hasUnsubscribe)
        <div class="mb-4 flex items-start gap-2 ui-alert bg-muted text-muted-foreground">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0 text-muted-foreground" />
            <p>The body has no <span class="font-mono text-foreground">unsubscribe_url</span>. We add an unsubscribe link to the footer when a broadcast is sent. Add it yourself if you want to choose where it goes.</p>
        </div>
    @endunless

    <form id="tpl-form" wire:submit="save" class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <div>
                        <label for="tpl-name" class="ui-label">Template name</label>
                        <input id="tpl-name" wire:model="name" @invalid('name') class="ui-field" placeholder="Newsletter November" required autocomplete="off">
                        <x-ui.error for="name" />
                    </div>
                    <div>
                        <label for="tpl-subject" class="ui-label">Subject</label>
                        <input id="tpl-subject" wire:model.live.debounce.500ms="subject" @invalid('subject') class="ui-field"
                               x-on:focus="$wire.setTarget('subject')" placeholder="Hi &#123;&#123; name &#125;&#125;, here is our news" autocomplete="off">
                        <x-ui.error for="subject" />
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base">Message</h2>
                    <button type="button" wire:click="$toggle('showText')" class="link-underline text-muted-foreground pointer-coarse:min-h-11">
                        {{ $showText ? 'Hide text version' : 'Add text version' }}
                    </button>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <x-ui.editor id="tpl-html" model="html" label="Message" hide-label live variables placeholder="Write the email" height="22rem" />
                        <x-ui.error for="html" />
                    </div>

                    @if ($showText)
                        <div>
                            <label for="tpl-text" class="ui-label">Text version <span class="text-muted-foreground">(optional, helps deliverability)</span></label>
                            <textarea id="tpl-text" wire:model.live.debounce.500ms="text" @invalid('text') rows="6"
                                      x-on:focus="$wire.setTarget('text')"
                                      class="ui-field text-sm" placeholder="Hi &#123;&#123; name &#125;&#125;, ..."></textarea>
                            <x-ui.error for="text" />
                        </div>
                    @endif
                </div>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-4">
            <x-ui.card :padding="false">
                <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
                    <h2 class="text-base">Variables</h2>
                    <x-ui.segmented small role="group" aria-label="Insert into">
                        @foreach (['subject' => 'Subject', 'html' => 'Message', 'text' => 'Text version'] as $value => $label)
                            <button type="button" wire:click="setTarget('{{ $value }}')" aria-pressed="{{ $target === $value ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </x-ui.segmented>
                </div>

                <div class="space-y-3 px-5 py-4">
                    <div>
                        <p class="mb-1.5 text-xs text-muted-foreground">Built in</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (['name' => 'Recipient name', 'email' => 'Email address', 'broadcast_name' => 'Broadcast name', 'unsubscribe_url' => 'Unsubscribe link'] as $key => $hint)
                                <button type="button" x-on:click="$wire.target === 'html' ? $dispatch('insert-variable', '{{ $key }}') : $wire.insert('{{ $key }}')" title="{{ $hint }}"
                                        class="ui-chip">
                                    {{ $key }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <p class="mb-1.5 text-xs text-muted-foreground">From contact fields</p>
                        @if ($customKeys === [])
                            <p class="text-sm text-muted-foreground">No custom fields yet. Import contacts with extra columns and they show up here.</p>
                        @else
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($customKeys as $key)
                                    <button type="button" x-on:click="$wire.target === 'html' ? $dispatch('insert-variable', '{{ $key }}') : $wire.insert('{{ $key }}')"
                                            class="ui-chip">
                                        {{ $key }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if ($used !== [])
                        <div class="border-t border-border pt-3">
                            <p class="mb-1.5 text-xs text-muted-foreground">Used in this template</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($used as $key)
                                    <span class="rounded-sm bg-muted px-1.5 py-0.5 font-mono text-xs">{{ $key }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card :padding="false" class="flex flex-col lg:flex-1">
                <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-3">
                    <div>
                        <h2 class="text-base">Preview</h2>
                        <p class="text-xs text-muted-foreground">Sample data: Raka Pratama, Lumen Nusantara.</p>
                    </div>
                    <x-ui.button variant="secondary" size="sm" wire:click="openPreview" class="shrink-0">
                        <x-ui.icon name="expand" class="size-3.5" /> Enlarge
                    </x-ui.button>
                </div>
                <div class="px-4 pt-3">
                    <p class="text-xs text-muted-foreground">Subject</p>
                    <p class="truncate text-sm" title="{{ $preview->subject }}">{{ $preview->subject }}</p>
                </div>
                <div class="mt-2 flex min-h-0 flex-1 flex-col">
                    <x-email-body :html="$preview->html" :text="$preview->text" height="h-[360px]" fill class="lg:min-h-0 lg:flex-1" />
                </div>
            </x-ui.card>
        </div>
    </form>

    @if ($showPreview)
        <x-ui.modal title="Preview email" close="$set('showPreview', false)" wide>
            <p class="text-xs text-muted-foreground">Subject</p>
            <p class="text-sm">{{ $preview->subject }}</p>
            <div class="mt-3 overflow-hidden rounded-lg border border-border">
                <x-email-body :html="$preview->html" :text="$preview->text" height="h-[55vh]" />
            </div>
        </x-ui.modal>
    @endif
</div>
