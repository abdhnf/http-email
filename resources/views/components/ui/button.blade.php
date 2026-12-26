@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button'])

@php
    $sizes = ['sm' => ' btn-sm', 'md' => '', 'lg' => ' btn-lg'];
    $variants = [
        'primary' => 'btn-primary',
        'secondary' => 'btn-outline-secondary',
        'ghost' => 'rz-btn-ghost',
        'danger' => 'btn-outline-danger',
    ];
    $classes = 'btn '.$variants[$variant].$sizes[$size].' whitespace-nowrap';
@endphp

@if ($href)
    <a href="{{ $href }}" wire:navigate {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
