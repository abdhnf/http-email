@props(['tone' => 'neutral'])

@php
    $tones = [
        'neutral' => 'ui-badge--neutral',
        'info' => 'bg-info-soft text-info',
        'ok' => 'bg-ok-soft text-ok',
        'warn' => 'bg-warn-soft text-warn',
        'bad' => 'bg-bad-soft text-bad',
    ];
@endphp

<span {{ $attributes->class('ui-badge '.$tones[$tone]) }}>{{ $slot }}</span>
