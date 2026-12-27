@props(['tag' => 'div', 'ground' => false, 'small' => false])

{{-- Tabs, filters or sub-navigation. The chosen item carries aria-current, aria-pressed or aria-selected. --}}
<{{ $tag }} x-sliding-pill {{ $attributes->class(['ui-segmented', 'ui-segmented--ground' => $ground, 'ui-segmented--sm' => $small]) }}>
    <span class="ui-segmented-pill" wire:ignore aria-hidden="true"></span>
    {{ $slot }}
</{{ $tag }}>
