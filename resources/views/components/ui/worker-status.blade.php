@props(['state', 'lastSeen' => null])

@php
    [$tone, $label] = match ($state) {
        'connected' => ['ok', 'Connected'],
        'disconnected' => ['bad', 'Disconnected'],
        'never' => ['warn', 'Never connected'],
        'disabled' => ['neutral', 'Disabled'],
        default => ['neutral', 'Receiving is off'],
    };
@endphp

<span {{ $attributes->class('inline-flex flex-wrap items-center gap-x-2 gap-y-1') }}>
    <x-ui.badge :$tone><span class="ui-dot" aria-hidden="true"></span>{{ $label }}</x-ui.badge>
    @if ($lastSeen && ! in_array($state, ['off', 'disabled'], true))
        <span class="text-sm text-muted-foreground">Last contact <time datetime="{{ $lastSeen->toIso8601String() }}" title="{{ $lastSeen->format('j M Y, H:i') }} UTC">{{ $lastSeen->diffForHumans() }}</time></span>
    @endif
</span>
