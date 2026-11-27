@props(['status'])

@php
    $tone = match ($status) {
        'sent', 'healthy', 'completed', 'subscribed' => 'ok',
        'failed', 'down', 'bounced' => 'bad',
        'queued', 'sending', 'scheduled', 'running' => 'accent',
        'degraded', 'limited', 'paused' => 'warn',
        default => 'neutral',
    };
@endphp

<x-ui.badge :tone="$tone" dot {{ $attributes }}>{{ ucfirst($status) }}</x-ui.badge>
