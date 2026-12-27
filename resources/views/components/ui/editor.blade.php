@props([
    'id', 'model',              // the Livewire property that holds the HTML
    'label' => 'Message', 'hideLabel' => false,
    'live' => false,            // send changes to the server while typing, for a preview
    'placeholder' => '', 'height' => '16rem',
    'source' => true,           // offer the HTML source, for hand-written layouts
    'variables' => false,       // a template: highlight variables and accept inserted ones
    'autofocus' => false,
])

@php
    $options = [
        'model' => $model, 'live' => $live, 'placeholder' => $placeholder, 'labelledby' => $id.'-label',
        'variables' => $variables, 'target' => $variables ? 'html' : null, 'autofocus' => $autofocus,
    ];
    $tools = [
        [['bold', 'Bold', 'bold'], ['italic', 'Italic', 'italic'], ['underline', 'Underline', 'underline'], ['strike', 'Strikethrough', 'strike']],
        [['bulletList', 'Bulleted list', 'list-bullet'], ['orderedList', 'Numbered list', 'list-number'], ['blockquote', 'Quote', 'quote']],
        [['left', 'Align left', 'align-left'], ['center', 'Align centre', 'align-center'], ['right', 'Align right', 'align-right']],
    ];
@endphp

{{-- The wrapper is updated by Livewire (validation state); everything inside belongs to Tiptap. --}}
<div class="ui-editor" x-data="mailEditor({{ Js::from($options) }})" style="--editor-height: {{ $height }}"
     @error($model) data-invalid="true" data-describedby="{{ \App\Support\FieldError::id($model) }}" @enderror
     @if ($variables) x-on:insert-variable.window="insert($event.detail)" @endif
     {{ $attributes }}>
    <div wire:ignore>
        {{-- Pressing a tool must not take the focus, and so the selection, out of the message. --}}
        <div class="ui-editor-bar" role="group" aria-label="Formatting" x-on:mousedown="$event.target.closest('button') && $event.preventDefault()">
            <span id="{{ $id }}-label" x-on:click="focus()" @class(['px-1.5', 'sr-only' => $hideLabel])>{{ $label }}</span>
            <div class="contents" x-show="!source">
                <select class="ui-editor-select" aria-label="Text style" :value="state.block" x-on:change="run($el.value)" :disabled="!ready">
                    <option value="p">Paragraph</option>
                    <option value="h1">Heading 1</option>
                    <option value="h2">Heading 2</option>
                    <option value="h3">Heading 3</option>
                </select>
                @foreach ($tools as $group)
                    <span class="ui-editor-sep" aria-hidden="true"></span>
                    @foreach ($group as [$command, $name, $icon])
                        <button type="button" class="ui-editor-tool" title="{{ $name }}" aria-label="{{ $name }}" :disabled="!ready" x-on:click="run('{{ $command }}')"
                                :aria-pressed="{{ $command === 'left' ? '!state.center && !state.right' : 'state.'.$command }} ? 'true' : 'false'"><x-ui.icon :name="$icon" /></button>
                    @endforeach
                @endforeach
                <span class="ui-editor-sep" aria-hidden="true"></span>
                <button type="button" class="ui-editor-tool" title="Link" aria-label="Link" :disabled="!ready" x-on:click="ask('link')" :aria-pressed="state.link ? 'true' : 'false'" :aria-expanded="panel === 'link'"><x-ui.icon name="link" /></button>
                <button type="button" class="ui-editor-tool" title="Image" aria-label="Image" :disabled="!ready" x-on:click="ask('image')" :aria-expanded="panel === 'image'"><x-ui.icon name="image" /></button>
                <button type="button" class="ui-editor-tool" title="Divider" aria-label="Divider" :disabled="!ready" x-on:click="run('rule')"><x-ui.icon name="minus" /></button>
                <button type="button" class="ui-editor-tool" title="Clear formatting" aria-label="Clear formatting" :disabled="!ready" x-on:click="run('clear')"><x-ui.icon name="clear-format" /></button>
                <span class="ui-editor-sep" aria-hidden="true"></span>
                <button type="button" class="ui-editor-tool" title="Undo" aria-label="Undo" :disabled="!state.canUndo" x-on:click="run('undo')"><x-ui.icon name="undo" /></button>
                <button type="button" class="ui-editor-tool" title="Redo" aria-label="Redo" :disabled="!state.canRedo" x-on:click="run('redo')"><x-ui.icon name="redo" /></button>
            </div>
            @if ($source)
                <button type="button" class="ui-editor-tool ml-auto flex! items-center gap-1.5" :disabled="!ready" x-show="!source" x-on:click="showSource()"><x-ui.icon name="code" /> HTML</button>
                <button type="button" class="ui-editor-tool ml-auto" x-show="source && !simplify" x-cloak x-on:click="showVisual()">Back to editor</button>
            @endif
        </div>

        <div x-show="panel" x-cloak class="flex flex-wrap items-end gap-2 border-b border-border p-2" x-on:keydown.escape.stop="panel = null; focus()" x-on:keydown.enter.prevent="apply()">
            <div class="min-w-48 flex-1">
                <label for="{{ $id }}-url" class="ui-label" x-text="panel === 'image' ? 'Image address' : 'Link address'">Address</label>
                <input id="{{ $id }}-url" x-ref="url" x-model="url" class="ui-field" type="text" inputmode="url" autocomplete="off" placeholder="https://">
            </div>
            <div class="min-w-40 flex-1" x-show="panel === 'image'">
                <label for="{{ $id }}-alt" class="ui-label">Description</label>
                <input id="{{ $id }}-alt" x-model="alt" class="ui-field" type="text" autocomplete="off">
            </div>
            <x-ui.button size="sm" variant="ghost" x-on:click="panel = null; focus()">Cancel</x-ui.button>
            <x-ui.button size="sm" variant="secondary" x-on:click="apply()"><span x-text="panel === 'link' && state.link && url.trim() === '' ? 'Remove link' : 'Insert'">Insert</span></x-ui.button>
        </div>

        @if ($source)
            <div x-show="source && simplify" x-cloak class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-border px-3 py-2">
                <p class="min-w-48 flex-1 text-muted-foreground">This HTML has parts the visual editor cannot keep, such as tables or inline styles, so it is shown as source.</p>
                <x-ui.button size="sm" variant="secondary" x-on:click="showVisual()">Simplify and edit visually</x-ui.button>
            </div>
            <textarea x-show="source" x-cloak x-ref="source" :value="html" x-on:input="typedSource()" x-on:focus="focused()" rows="16" spellcheck="false" aria-label="{{ $label }}, HTML source"></textarea>
        @endif
        <div x-show="!source" x-ref="mount" style="min-height: {{ $height }}"></div>
    </div>
</div>
