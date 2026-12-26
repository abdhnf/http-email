@props(['tone' => 'neutral', 'dot' => false])

@php
    $tones = [
        'neutral' => 'bg-surface-2 text-muted',
        'accent' => 'bg-accent-soft text-accent',
        'ok' => 'bg-ok-soft text-ok',
        'warn' => 'bg-warn-soft text-warn',
        'bad' => 'bg-bad-soft text-bad',
    ];
@endphp

<span {{ $attributes->class('badge '.$tones[$tone]) }}>
    @if ($dot)<span class="rz-dot" aria-hidden="true"></span>@endif
    {{ $slot }}
</span>
