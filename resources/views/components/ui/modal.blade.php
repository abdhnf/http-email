@props(['title', 'close', 'wide' => false])

{{-- Rendered only while open (wrap in @if). $close is the Livewire expression that closes it. --}}
<div @class(['rz-sheet is-open', 'rz-sheet--lg' => $wide])
     x-data x-trap.inert.noscroll="true" x-on:keydown.escape.window="$wire.{{ $close }}" role="dialog" aria-modal="true" aria-label="{{ $title }}">
    <div class="rz-sheet-backdrop" wire:click="{{ $close }}"></div>
    <div class="rz-sheet-panel">
        <div class="rz-sheet-header items-center pt-4">
            <h2 class="text-[17px] font-semibold">{{ $title }}</h2>
            <button type="button" wire:click="{{ $close }}" class="rz-theme-dialog-close" aria-label="Close"><x-ui.icon name="x" class="size-4" /></button>
        </div>
        <div class="rz-sheet-body block">
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="rz-sheet-footer">{{ $footer }}</div>
        @endisset
    </div>
</div>
