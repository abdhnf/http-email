@props(['status'])

@php
    $tone = match ($status) {
        'sent', 'healthy', 'completed', 'subscribed' => 'ok',
        'failed', 'down', 'bounced' => 'bad',
        'queued', 'sending', 'scheduled', 'running' => 'info',
        'degraded', 'limited', 'paused' => 'warn',
        default => 'neutral',
    };
@endphp

<x-ui.badge :tone="$tone" :attributes="$attributes"><span class="ui-dot" aria-hidden="true"></span>{{ ucfirst($status) }}</x-ui.badge>
