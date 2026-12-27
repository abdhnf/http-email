@props(['id', 'options' => []])

{{-- A text field that offers earlier values. Everything else on the tag belongs to the input. --}}
<div x-data="uiSuggest" class="min-w-0" x-on:keydown="key($event)">
    <input id="{{ $id }}" x-ref="input" {{ $attributes->class('ui-field') }} autocomplete="off"
           @if ($options !== []) role="combobox" aria-autocomplete="list" aria-expanded="false" x-bind:aria-expanded="open" aria-controls="{{ $id }}-list" x-bind:aria-activedescendant="open ? active : null"
           x-on:click="expand()" x-on:input="expand()" @endif
           @if ($field = $attributes->wire('model')->value()) @invalid($field) @endif>
    <div popover="manual" class="ui-pop" x-ref="panel" wire:ignore.self>
        <div class="ui-options" role="listbox" id="{{ $id }}-list" x-ref="list" aria-label="Names already in use">
            @foreach ($options as $option)
                <div role="option" id="{{ $id }}-{{ $loop->index }}" x-on:click="pick($el)" x-on:pointermove="$el.dataset.active === undefined && highlight($el, false)">{{ $option }}</div>
            @endforeach
        </div>
    </div>
</div>
