@props(['title', 'close', 'wide' => false])

{{-- Rendered only while open (wrap in @if). $close is the Livewire expression that closes it. --}}
<div class="ui-overlay" x-data x-trap.inert.noscroll="true" x-on:keydown.escape.window="$wire.{{ $close }}">
    <div class="ui-backdrop" wire:click="{{ $close }}"></div>
    <div @class(['ui-dialog', 'ui-dialog--wide' => $wide]) role="dialog" aria-modal="true" aria-label="{{ $title }}">
        <div class="flex items-center justify-between gap-3 px-5 pb-1 pt-4">
            <h2 class="text-base">{{ $title }}</h2>
            <button type="button" wire:click="{{ $close }}" class="ui-icon-btn -mr-2" aria-label="Close"><x-ui.icon name="x" /></button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-5 pt-3">
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="flex flex-wrap justify-end gap-2 border-t border-border px-5 py-3">{{ $footer }}</div>
        @endisset
    </div>
</div>
