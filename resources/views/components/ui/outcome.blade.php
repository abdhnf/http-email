@props(['result' => null])

{{-- What an action answered, next to its button. $result: ['ok' => bool, 'text' => string] or null. The region stays, so changes are read aloud, and a new answer scrolls into view. --}}
<div role="status">
    @if ($result)
        <p wire:key="outcome-{{ md5($result['text']) }}" x-data x-init="$el.scrollIntoView({ block: 'nearest' })" {{ $attributes->class(['ui-alert', $result['ok'] ? 'bg-ok-soft text-ok' : 'bg-bad-soft text-bad']) }}>{{ $result['text'] }}</p>
    @endif
</div>
