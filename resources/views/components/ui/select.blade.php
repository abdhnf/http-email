@props([
    'options' => [],        // value => label
    'id' => null,
    'label' => null,        // names the field when no <label> does
    'search' => null,       // a search box above the list; by default once the list is long
    'small' => false,
    'plain' => false,       // no field around it, for a toolbar
    'disabled' => false,
    'required' => false,
])

@php
    // Bound with wire:model on a Livewire property, or with x-model inside an Alpine component.
    $field = $attributes->wire('model')->value() ?: null;
    $id ??= 'select-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $field ?? $label ?? 'field'));
    $value = $field ? (string) data_get(app('livewire')->current(), $field) : '';
    $search ??= count($options) > 8;
    $binding = $attributes->filter(fn ($v, $k) => str_starts_with($k, 'wire:model') || $k === 'x-model');
@endphp

<div x-data="uiSelect" x-modelable="value" {{ $binding }} {{ $attributes->except(array_keys($binding->getAttributes()))->class(['ui-select', 'ui-select--sm' => $small, 'ui-select--plain' => $plain]) }}
     x-on:keydown="key($event)">
    <button type="button" id="{{ $id }}" x-ref="trigger" x-on:click="open ? collapse() : expand()" @class(['ui-select-trigger', 'ui-field' => ! $plain])
            role="combobox" aria-haspopup="listbox" aria-expanded="false" x-bind:aria-expanded="open" aria-controls="{{ $id }}-list" x-bind:aria-activedescendant="open ? active : null"
            @if ($label) aria-label="{{ $label }}" @endif @if ($required) aria-required="true" @endif @disabled($disabled)
            @if ($field) @invalid($field) @endif>
        <span class="truncate" x-ref="label" x-text="label">{{ $options[$value] ?? reset($options) }}</span>
        <x-ui.icon name="unfold" class="text-muted-foreground" />
    </button>
    <div popover="manual" class="ui-pop" x-ref="panel" wire:ignore.self>
        @if ($search)
            <div class="ui-pop-search">
                <x-ui.icon name="search" class="text-muted-foreground" />
                <input type="text" x-ref="search" x-model="query" placeholder="Search" autocomplete="off" spellcheck="false"
                       role="combobox" aria-label="Search the list" aria-expanded="true" aria-autocomplete="list" aria-controls="{{ $id }}-list" x-bind:aria-activedescendant="active">
            </div>
        @endif
        <div class="ui-options" role="listbox" id="{{ $id }}-list" x-ref="list" aria-label="{{ $label ?? 'Options' }}">
            @foreach ($options as $key => $text)
                <div role="option" id="{{ $id }}-{{ $loop->index }}" data-value="{{ $key }}" aria-selected="{{ (string) $key === $value ? 'true' : 'false' }}"
                     x-on:click="pick($el)" x-on:pointermove="$el.dataset.active === undefined && highlight($el, false)">{{ $text }}</div>
            @endforeach
        </div>
        @if ($search)
            <p x-show="empty" x-cloak class="px-2 py-3 text-center text-muted-foreground">Nothing matches.</p>
        @endif
    </div>
</div>
