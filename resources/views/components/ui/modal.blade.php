@props(['title', 'close', 'wide' => false])

{{-- Rendered only while open (wrap in @if). $close is the Livewire expression that closes it. --}}
<div class="ui-overlay" x-data="{ scrolled: false }" x-trap.inert.noscroll="true" x-on:keydown.escape.window="$wire.{{ $close }}">
    <div class="ui-backdrop" wire:click="{{ $close }}"></div>
    <div @class(['ui-dialog', 'ui-dialog--wide' => $wide]) role="dialog" aria-modal="true" aria-label="{{ $title }}">
        <div class="ui-dialog-title" x-bind:data-scrolled="scrolled">
            <h2 class="text-base">{{ $title }}</h2>
            <button type="button" wire:click="{{ $close }}" class="ui-icon-btn" aria-label="Close"><x-ui.icon name="x" /></button>
        </div>
        <div class="ui-dialog-body" x-on:scroll.passive="scrolled = $el.scrollTop > 0">
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="flex flex-wrap justify-end gap-2 border-t border-border px-5 py-3">{{ $footer }}</div>
        @endisset
    </div>
</div>
