@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button'])

@php
    $sizes = ['sm' => ' ui-btn--sm', 'md' => '', 'lg' => ' ui-btn--lg'];
    $variants = [
        'primary' => 'ui-btn--primary',
        'secondary' => 'ui-btn--secondary',
        'ghost' => 'ui-btn--ghost',
        'danger' => 'ui-btn--danger',
    ];
    $classes = 'ui-btn '.$variants[$variant].$sizes[$size];
@endphp

@if ($href)
    <a href="{{ $href }}" wire:navigate {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
