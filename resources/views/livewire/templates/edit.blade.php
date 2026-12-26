<div>
    <x-ui.page-header :title="$template ? 'Edit template' : 'New template'"
        description="Write the subject and body once. Variables are filled in for each contact when a broadcast is sent.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('templates')"><x-ui.icon name="chevron-left" class="size-4" /> Templates</x-ui.button>
            <x-ui.button type="submit" form="tpl-form" wire:loading.attr="disabled" wire:target="save">Save template</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($unknown !== [])
        <div class="mb-4 flex items-start gap-2 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <div>
                <p class="font-medium">Unknown variables</p>
                <p class="mt-0.5">
                    @foreach ($unknown as $u)<span class="mr-1 font-mono">{{ $u }}</span>@endforeach
                    Check the spelling. A variable we cannot find is sent as empty text.
                </p>
            </div>
        </div>
    @endif

    @unless ($hasUnsubscribe)
        <div class="mb-4 flex items-start gap-2 rounded-xl border border-line bg-surface-2 px-4 py-3 text-[13px] text-muted">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0 text-muted" />
            <p>The body has no <span class="font-mono text-ink">unsubscribe_url</span>. We add an unsubscribe link to the footer when a broadcast is sent. Add it yourself if you want to choose where it goes.</p>
        </div>
    @endunless

    <form id="tpl-form" wire:submit="save" class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <div>
                        <label for="tpl-name" class="form-label">Template name</label>
                        <input id="tpl-name" wire:model="name" @invalid('name') class="form-control" placeholder="Newsletter November" required autocomplete="off">
                        <x-ui.error for="name" />
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="tpl-subject" class="form-label">Subject</label>
                            <span class="mb-1.5 text-[12px] text-muted">click a variable to insert it</span>
                        </div>
                        <input id="tpl-subject" wire:model.live.debounce.500ms="subject" @invalid('subject') class="form-control"
                               x-on:focus="$wire.setTarget('subject')" placeholder="Hi &#123;&#123; name &#125;&#125;, here is our news" autocomplete="off">
                        <x-ui.error for="subject" />
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padding="false">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3">
                    <div class="flex items-center gap-2">
                        <p class="text-[14px] font-semibold">Body</p>
                        <span class="text-[12px] text-muted">insert into:</span>
                        <div class="inline-flex rounded-control border border-line p-0.5 text-[12px]">
                            @foreach (['subject' => 'Subject', 'html' => 'HTML', 'text' => 'Text'] as $value => $label)
                                <button type="button" wire:click="setTarget('{{ $value }}')" @class([
                                    'rounded-md px-2 py-0.5',
                                    'bg-accent text-accent-fg' => $target === $value,
                                    'text-muted hover:text-ink' => $target !== $value,
                                ])>{{ $label }}</button>
                            @endforeach
                        </div>
                    </div>
                    <button type="button" wire:click="$toggle('showText')" class="text-[12.5px] text-accent hover:underline">
                        {{ $showText ? 'Hide text version' : 'Add text version' }}
                    </button>
                </div>

                <div class="space-y-4 p-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-1">
                            <label for="tpl-html" class="form-label mb-0 mr-1">HTML</label>
                            <div class="mb-1.5 flex flex-wrap items-center gap-1" role="toolbar" aria-label="HTML formatting">
                                @foreach ([
                                    ['<strong>', '</strong>', 'B', 'Bold'],
                                    ['<em>', '</em>', 'I', 'Italic'],
                                    ['<u>', '</u>', 'U', 'Underline'],
                                    ['<a href="">', '</a>', 'Link', 'Link'],
                                    ['<h2>', '</h2>', 'H2', 'Section heading'],
                                    ["<ul>\n  <li>", "</li>\n</ul>", 'List', 'Bulleted list'],
                                    ['<blockquote>', '</blockquote>', 'Quote', 'Block quote'],
                                ] as [$open, $close, $label, $hint])
                                    <button type="button" title="{{ $hint }}"
                                            x-on:click="window.mailrouteWrapSelection($refs.body, @js($open), @js($close))"
                                            class="grid h-8 min-w-8 pointer-coarse:h-11 pointer-coarse:min-w-11 place-items-center rounded-control border border-line px-2 text-[12px] font-medium text-muted transition-colors hover:border-accent hover:text-accent">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <textarea id="tpl-html" x-ref="body" wire:model.live.debounce.500ms="html" @invalid('html') rows="16" spellcheck="false"
                                  x-on:focus="$wire.setTarget('html')"
                                  class="form-control font-mono text-[12.5px] leading-relaxed" placeholder="<h1>Hi &#123;&#123; name &#125;&#125;</h1>"></textarea>
                        <p class="mt-1.5 text-[12px] text-muted">The format buttons wrap the selected text in plain HTML tags. Scripts never run.</p>
                        <x-ui.error for="html" />
                    </div>

                    @if ($showText)
                        <div>
                            <label for="tpl-text" class="form-label">Text version <span class="font-normal text-muted">(optional, helps deliverability)</span></label>
                            <textarea id="tpl-text" wire:model.live.debounce.500ms="text" @invalid('text') rows="6"
                                      x-on:focus="$wire.setTarget('text')"
                                      class="form-control text-[13.5px] leading-relaxed" placeholder="Hi &#123;&#123; name &#125;&#125;, ..."></textarea>
                            <x-ui.error for="text" />
                        </div>
                    @endif
                </div>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-4">
            <x-ui.card :padding="false">
                <div class="border-b border-line px-5 py-3">
                    <p class="text-[14px] font-semibold">Variables</p>
                    <p class="text-[12px] text-muted">Inserted into the <span class="font-medium text-ink">{{ ['subject' => 'subject', 'html' => 'HTML body', 'text' => 'text version'][$target] }}</span>.</p>
                </div>

                <div class="space-y-3 px-5 py-4">
                    <div>
                        <p class="eyebrow mb-1.5">Built in</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (['name' => 'Recipient name', 'email' => 'Email address', 'broadcast_name' => 'Broadcast name', 'unsubscribe_url' => 'Unsubscribe link'] as $key => $hint)
                                <button type="button" wire:click="insert('{{ $key }}')" title="{{ $hint }}"
                                        class="rounded-full border border-line px-2 py-0.5 font-mono text-[11.5px] text-muted transition-colors hover:border-accent hover:text-accent">
                                    {{ $key }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <p class="eyebrow mb-1.5">From contact fields</p>
                        @if ($customKeys === [])
                            <p class="text-[12.5px] text-muted">No custom fields yet. Import contacts with extra columns and they show up here.</p>
                        @else
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($customKeys as $key)
                                    <button type="button" wire:click="insert('{{ $key }}')"
                                            class="rounded-full border border-line px-2 py-0.5 font-mono text-[11.5px] text-muted transition-colors hover:border-accent hover:text-accent">
                                        {{ $key }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if ($used !== [])
                        <div class="border-t border-line pt-3">
                            <p class="eyebrow mb-1.5">Used in this template</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($used as $key)
                                    <span class="rounded-full bg-accent-soft px-2 py-0.5 font-mono text-[11.5px] text-accent">{{ $key }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card :padding="false" class="flex flex-col lg:flex-1">
                <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-3">
                    <div>
                        <p class="text-[14px] font-semibold">Preview</p>
                        <p class="text-[12px] text-muted">Sample data: Raka Pratama, Lumen Nusantara.</p>
                    </div>
                    <x-ui.button variant="secondary" size="sm" wire:click="openPreview" class="shrink-0">
                        <x-ui.icon name="expand" class="size-3.5" /> Enlarge
                    </x-ui.button>
                </div>
                <div class="px-4 pt-3">
                    <p class="text-[12px] text-muted">Subject</p>
                    <p class="truncate text-[13.5px] font-medium" title="{{ $preview->subject }}">{{ $preview->subject }}</p>
                </div>
                <div class="mt-2 flex min-h-0 flex-1 flex-col">
                    <x-email-body :html="$preview->html" :text="$preview->text" height="h-[360px]" fill class="lg:min-h-0 lg:flex-1" />
                </div>
            </x-ui.card>
        </div>
    </form>

    @if ($showPreview)
        <x-ui.modal title="Preview email" close="$set('showPreview', false)" wide>
            <p class="text-[12px] text-muted">Subject</p>
            <p class="text-[14px] font-medium">{{ $preview->subject }}</p>
            <div class="mt-3 overflow-hidden rounded-xl border border-line">
                <x-email-body :html="$preview->html" :text="$preview->text" height="h-[55vh]" />
            </div>
        </x-ui.modal>
    @endif
</div>
