@props(['padding' => true])

<div {{ $attributes->class(['card', 'p-5 sm:p-6' => $padding]) }}>
    {{ $slot }}
</div>
