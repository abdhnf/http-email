@props(['id', 'label', 'open' => false])

{{-- A part of the page behind a button. Opening it moves the focus to its first field. --}}
<div x-data="{ open: @js((bool) $open) }" {{ $attributes }}>
    <button type="button" class="ui-btn ui-btn--ghost ui-btn--lg w-full" aria-controls="{{ $id }}" aria-expanded="{{ $open ? 'true' : 'false' }}"
            x-bind:aria-expanded="open.toString()"
            x-on:click="open = ! open; open && $nextTick(() => $refs.panel.querySelector('input:not([hidden])')?.focus())">
        {{ $label }}
        <x-ui.icon name="chevron-down" class="ui-collapsible-arrow" />
    </button>
    <div id="{{ $id }}" x-ref="panel" @class(['ui-collapsible', 'is-open' => $open]) x-bind:class="{ 'is-open': open }">
        <div>{{ $slot }}</div>
    </div>
</div>
