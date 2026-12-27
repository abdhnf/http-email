<div class="flex min-h-[calc(100dvh-14rem)] flex-col md:-mb-24 md:min-h-[calc(100dvh-9.5rem)] lg:-mb-10 lg:min-h-[calc(100dvh-7rem)]">
    <x-ui.page-header title="New broadcast"
        description="Pick an audience, write the email, set the delivery, then review. The content is copied when the broadcast starts, so later template edits do not change it.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('broadcasts')"><x-ui.icon name="chevron-left" /> Broadcasts</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Stepper --}}
    <ol class="mb-5 flex flex-wrap gap-x-6 gap-y-2 max-sm:hidden">
        @foreach ([1 => 'Audience', 2 => 'Content', 3 => 'Delivery', 4 => 'Review'] as $number => $label)
            <li @class(['ui-step', 'is-active' => $step === $number, 'is-done' => $step > $number]) @if ($step === $number) aria-current="step" @endif>
                <span class="ui-step-num">@if ($step > $number)<x-ui.icon name="check" class="size-3" />@else{{ $number }}@endif</span>
                {{ $label }}
            </li>
        @endforeach
    </ol>

    {{-- KPI: how many people this broadcast reaches. The review bento shows it on its own card. --}}
    @if ($step !== 4)
        <x-ui.card class="mb-4">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs text-muted-foreground">Audience</p>
                    <p class="mt-1 text-2xl leading-none tabular-nums">{{ number_format($audience) }}</p>
                    <p class="mt-1 truncate text-sm text-muted-foreground">
                        subscribed contacts · {{ $form['list_id'] && $lists->firstWhere('id', $form['list_id']) ? $lists->firstWhere('id', $form['list_id'])->name : 'all lists' }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @if ($form['list_id'] && $lists->firstWhere('id', $form['list_id']))
                        <x-ui.badge tone="info">{{ $lists->firstWhere('id', $form['list_id'])->name }}</x-ui.badge>
                    @else
                        <x-ui.badge>All lists</x-ui.badge>
                    @endif
                    @if ($audience === 0)
                        <x-ui.badge tone="warn"><span class="ui-dot" aria-hidden="true"></span>No recipients yet</x-ui.badge>
                    @endif
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($step === 1)
        <x-ui.card>
            <h2 class="text-base">Audience</h2>
            <p class="mt-1 text-sm text-muted-foreground">Only subscribed contacts are included. Anyone who unsubscribes while it is running is skipped.</p>

            <div class="mt-4 space-y-4">
                <div>
                    <label for="wz-name" class="ui-label">Broadcast name</label>
                    <input id="wz-name" wire:model="form.name" @invalid('form.name') class="ui-field" placeholder="Newsletter November" required>
                    <x-ui.error for="form.name" />
                </div>
                <div>
                    <label for="wz-list" class="ui-label">List</label>
                    <select id="wz-list" wire:model.live="form.list_id" @invalid('form.list_id') class="ui-field">
                        <option value="">All subscribed contacts</option>
                        @foreach ($lists as $l)
                            <option value="{{ $l->id }}">{{ $l->name }} ({{ $l->contacts_count }})</option>
                        @endforeach
                    </select>
                    <x-ui.error for="form.list_id" />
                    <p class="mt-2 text-sm text-muted-foreground">
                        Current audience: <span class="text-foreground">{{ number_format($audience) }}</span> {{ Str::plural('recipient', $audience) }}.
                    </p>
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($step === 2)
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-ui.card class="flex flex-col">
                <h2 class="text-base">Content</h2>
                <p class="mt-1 text-sm text-muted-foreground">Pick a template to fill in everything at once, or write it here.</p>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="wz-tpl" class="ui-label">Template <span class="text-muted-foreground">(optional)</span></label>
                        <select id="wz-tpl" wire:model.live="form.template_id" @invalid('form.template_id') class="ui-field">
                            <option value="">No template (write it here)</option>
                            @foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                        </select>
                        <x-ui.error for="form.template_id" />
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="wz-from" class="ui-label">From</label>
                            <input id="wz-from" wire:model="form.from" @invalid('form.from') class="ui-field" placeholder="Acme &#60;hello@acme.com&#62;" autocomplete="off" required>
                            <x-ui.error for="form.from" />
                            @unless ($hasDefaultFrom)
                                <p class="mt-1.5 text-xs text-muted-foreground">Set a default in Settings, under Sending.</p>
                            @endunless
                        </div>
                        <div>
                            <label for="wz-reply" class="ui-label">Reply-To <span class="text-muted-foreground">(optional)</span></label>
                            <input id="wz-reply" wire:model="form.reply_to" @invalid('form.reply_to') class="ui-field" placeholder="support@acme.com" autocomplete="off">
                            <x-ui.error for="form.reply_to" />
                        </div>
                    </div>

                    <div>
                        <label for="wz-subject" class="ui-label">Subject</label>
                        <input id="wz-subject" wire:model.live.debounce.500ms="form.subject" @invalid('form.subject') class="ui-field" placeholder="Hi &#123;&#123; name &#125;&#125;, here is our news" required>
                        <x-ui.error for="form.subject" />
                    </div>

                    <div>
                        <p class="mb-1.5">Message</p>
                        <x-ui.editor id="wz-html" model="form.html" label="Message" hide-label live variables placeholder="Write the email" height="20rem" />
                        <x-ui.error for="form.html" />
                    </div>

                    <div>
                        <label for="wz-text" class="ui-label">Text version <span class="text-muted-foreground">(optional)</span></label>
                        <textarea id="wz-text" wire:model="form.text" @invalid('form.text') rows="4" class="ui-field text-sm"></textarea>
                        <x-ui.error for="form.text" />
                    </div>

                    <div class="ui-well p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-sm">Insert a variable into</p>
                            <x-ui.segmented small role="group" aria-label="Insert into">
                                @foreach (['subject' => 'Subject', 'html' => 'Message', 'text' => 'Text version'] as $value => $label)
                                    <button type="button" wire:click="setTarget('{{ $value }}')" aria-pressed="{{ $target === $value ? 'true' : 'false' }}">{{ $label }}</button>
                                @endforeach
                            </x-ui.segmented>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ([
                                'name' => 'Recipient name',
                                'email' => 'Email address',
                                'broadcast_name' => 'Broadcast name',
                                'unsubscribe_url' => 'Unsubscribe link',
                            ] as $key => $hint)
                                <button type="button" x-on:click="$wire.target === 'html' ? $dispatch('insert-variable', '{{ $key }}') : $wire.insert('{{ $key }}')" title="{{ $hint }}"
                                        class="ui-chip">{{ $key }}</button>
                            @endforeach
                            @foreach ($customKeys as $key)
                                <button type="button" x-on:click="$wire.target === 'html' ? $dispatch('insert-variable', '{{ $key }}') : $wire.insert('{{ $key }}')"
                                        class="ui-chip">{{ $key }}</button>
                            @endforeach
                        </div>

                        @if ($customKeys === [])
                            <p class="mt-2 text-xs text-muted-foreground">
                                No custom fields yet. Add them to a contact under Custom fields, or import them.
                            </p>
                        @endif
                        <p class="mt-2 text-xs text-muted-foreground">Values come from each contact when the email is sent.</p>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padding="false" class="flex flex-col">
                <div class="flex items-start justify-between gap-3 border-b border-border px-5 py-3">
                    <div>
                        <p class="text-sm">Preview</p>
                        <p class="text-xs text-muted-foreground">Sample data: Raka Pratama, Lumen Nusantara.</p>
                    </div>
                    @if ($preview)
                        <x-ui.button variant="secondary" size="sm" wire:click="openPreview" class="shrink-0">
                            <x-ui.icon name="expand" class="size-3.5" /> Enlarge
                        </x-ui.button>
                    @endif
                </div>
                @if ($preview)
                    <div class="px-4 pt-3">
                        <p class="text-xs text-muted-foreground">Subject</p>
                        <p class="truncate text-sm" title="{{ $preview->subject }}">{{ $preview->subject }}</p>
                    </div>
                    <div class="mt-2 flex min-h-0 flex-1 flex-col">
                        <x-email-body :html="$preview->html" :text="$preview->text" height="h-[380px]" fill class="lg:min-h-0 lg:flex-1" />
                    </div>
                @else
                    <x-ui.empty title="Nothing to preview" description="Write a subject or a body to see it here." />
                @endif
            </x-ui.card>
        </div>
    @endif

    @if ($step === 3)
        <x-ui.card>
            <h2 class="text-base">Delivery</h2>
            <p class="mt-1 text-sm text-muted-foreground">By default the broadcast starts now and goes as fast as your provider quotas allow. Set a limit per minute to build up volume slowly.</p>

            <div class="mt-4 space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="wz-route" class="ui-label">Route <span class="text-muted-foreground">(optional)</span></label>
                        <select id="wz-route" wire:model="form.route" @invalid('form.route') class="ui-field">
                            <option value="">Follow the routing rules</option>
                            @foreach ($routes as $r)<option value="{{ $r->name }}">{{ $r->name }}</option>@endforeach
                        </select>
                        <x-ui.error for="form.route" />
                    </div>
                    <div>
                        <label for="wz-rate" class="ui-label">Limit per minute <span class="text-muted-foreground">(optional)</span></label>
                        <input id="wz-rate" wire:model="form.per_minute" @invalid('form.per_minute') class="ui-field" inputmode="numeric" placeholder="e.g. 60">
                        <x-ui.error for="form.per_minute" />
                    </div>
                </div>

                <div class="border-t border-border pt-4">
                    <span class="ui-label">When to send</span>
                    <div class="mt-1 flex flex-col gap-2 text-sm sm:flex-row sm:gap-6">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="form.schedule_mode" value="now" class="ui-check"> Send now
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="form.schedule_mode" value="later" class="ui-check"> Schedule
                        </label>
                    </div>

                    @if ($form['schedule_mode'] === 'later')
                        <div class="mt-3 sm:w-64">
                            <label for="wz-when" class="sr-only">Date and time</label>
                            <input id="wz-when" type="datetime-local" wire:model="form.scheduled_at" @invalid('form.scheduled_at') class="ui-field">
                            <x-ui.error for="form.scheduled_at" />
                        </div>
                    @endif
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($step === 4)
        <x-ui.card class="space-y-3">
            {{-- Header + status --}}
            <div class="flex flex-col gap-3 border-b border-border pb-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5">
                        <h2 class="text-base">Review</h2>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">Check everything once more before it goes out.</p>
                </div>
                <div class="self-start">
                    @if ($reviewSchedule['scheduled'])
                        <x-ui.badge tone="info" title="{{ $reviewSchedule['hint'] }}"><x-ui.icon name="clock" class="size-3.5" /> Scheduled · {{ $reviewSchedule['label'] }}</x-ui.badge>
                    @else
                        <x-ui.badge tone="ok" title="{{ $reviewSchedule['hint'] }}"><span class="ui-dot" aria-hidden="true"></span>Send now</x-ui.badge>
                    @endif
                </div>
            </div>

            {{-- Highlight: campaign name + reach --}}
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div class="ui-well flex flex-col justify-between sm:p-5 md:col-span-2">
                    <div class="min-w-0">
                        <p class="text-xs text-muted-foreground">Broadcast name</p>
                        <p class="mt-1 break-words text-base">{{ $form['name'] !== '' ? $form['name'] : 'Not set' }}</p>
                    </div>
                    <div class="mt-3 flex min-w-0 flex-wrap items-center gap-2">
                        <div class="flex min-w-[12rem] flex-1 items-center gap-1.5 text-muted-foreground">
                            <x-ui.icon name="mail" class="size-3.5 shrink-0 text-muted-foreground" />
                            <span class="shrink-0">Subject:</span>
                            <span class="truncate text-foreground" title="{{ $form['subject'] }}">{{ $form['subject'] !== '' ? $form['subject'] : 'Not set' }}</span>
                        </div>
                        @if ($preview)
                            <x-ui.button variant="secondary" size="sm" wire:click="openPreview" class="shrink-0">
                                <x-ui.icon name="expand" class="size-3.5" /> Preview email
                            </x-ui.button>
                        @endif
                    </div>
                    <p class="mt-2 text-xs text-muted-foreground">Body: <span class="text-foreground">{{ $reviewBody }}</span></p>
                </div>

                <div class="flex flex-col justify-between rounded-lg bg-primary p-4 text-primary-foreground shadow-primary sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs text-primary-foreground">Recipients</p>
                        <x-ui.icon name="users" class="size-4 text-primary-foreground" />
                    </div>
                    <div class="mt-2">
                        <p class="text-2xl leading-none tabular-nums">{{ number_format($audience) }}<span class="ml-1 text-sm">{{ Str::plural('contact', $audience) }}</span></p>
                        <p class="mt-1.5 text-xs text-primary-foreground">All subscribed</p>
                    </div>
                </div>
            </div>

            {{-- Grouped details --}}
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <div class="px-1 py-2">
                    <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <x-ui.icon name="contact-card" class="size-3.5" /> Sender
                    </p>
                    <dl class="mt-3 space-y-2.5 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">From</dt>
                            <dd class="break-all">{{ $form['from'] !== '' ? $form['from'] : 'Not set' }}</dd>
                        </div>
                        <div class="border-t border-border pt-2">
                            <dt class="text-xs text-muted-foreground">Reply-To</dt>
                            <dd class="break-all {{ $form['reply_to'] !== '' ? '' : 'text-muted-foreground' }}">{{ $form['reply_to'] !== '' ? $form['reply_to'] : 'Not set' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="px-1 py-2">
                    <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <x-ui.icon name="template" class="size-3.5" /> Content and audience
                    </p>
                    <dl class="mt-3 space-y-2.5 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">Template</dt>
                            <dd>{{ $form['template_id'] ? optional($templates->firstWhere('id', $form['template_id']))->name : 'No template' }}</dd>
                        </div>
                        <div class="border-t border-border pt-2">
                            <dt class="text-xs text-muted-foreground">Audience</dt>
                            <dd>{{ $form['list_id'] ? optional($lists->firstWhere('id', $form['list_id']))->name : 'All subscribed contacts' }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="px-1 py-2">
                    <p class="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <x-ui.icon name="route" class="size-3.5" /> Delivery
                    </p>
                    <dl class="mt-3 space-y-2.5 text-sm">
                        <div>
                            <dt class="text-xs text-muted-foreground">Route</dt>
                            <dd class="mt-0.5">
                                @if ($form['route'] !== '')
                                    <span class="inline-flex items-center rounded-md bg-muted px-2 py-0.5 text-xs">{{ $form['route'] }}</span>
                                @else
                                    <span class="text-muted-foreground">Follow the routing rules</span>
                                @endif
                            </dd>
                        </div>
                        <div class="border-t border-border pt-2">
                            <dt class="text-xs text-muted-foreground">Limit per minute</dt>
                            <dd>{{ $form['per_minute'] !== '' ? $form['per_minute'].' emails' : 'As fast as the providers allow' }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            {{-- Note --}}
            <div class="ui-alert bg-warn-soft text-warn">
                <x-ui.icon name="alert" class="mt-0.5" />
                <p>The recipient list is fixed once the broadcast starts. We add an unsubscribe link if the body does not have one.</p>
            </div>
        </x-ui.card>
    @endif

    {{-- Sticky step actions --}}
    <div class="sticky bottom-0 z-20 mt-auto -mx-4 border-t border-border bg-background px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] max-md:bottom-[calc(4.6rem+env(safe-area-inset-bottom))] max-md:pb-3">
        <div class="flex flex-wrap items-center gap-2">
            @if ($step > 1)
                <x-ui.button variant="secondary" wire:click="back"><x-ui.icon name="chevron-left" /> Back</x-ui.button>
            @endif
            @if ($step < 4)
                <x-ui.button wire:click="next" wire:loading.attr="disabled" wire:target="next" class="flex-1 sm:flex-none">Continue</x-ui.button>
            @else
                <x-ui.button wire:click="start" wire:loading.attr="disabled" wire:target="start" class="flex-1 sm:flex-none">
                    <x-ui.icon name="send" /> Start broadcast
                </x-ui.button>
            @endif
            <p class="text-sm text-muted-foreground sm:ml-auto">Step {{ $step }} of 4</p>
        </div>
    </div>

    @if ($showPreview)
        <x-ui.modal title="Preview email" close="$set('showPreview', false)" wide>
            @if ($preview)
                <p class="text-xs text-muted-foreground">Subject</p>
                <p class="text-sm">{{ $preview->subject }}</p>
                <div class="mt-3 overflow-hidden rounded-lg border border-border">
                    <x-email-body :html="$preview->html" :text="$preview->text" height="h-[55vh]" />
                </div>
            @else
                <p class="text-sm text-muted-foreground">There is nothing to preview yet.</p>
            @endif
        </x-ui.modal>
    @endif
</div>
