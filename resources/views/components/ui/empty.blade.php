@props(['title', 'description' => null])

<div {{ $attributes->class('rz-empty px-6 py-12') }}>
    <p class="text-[15px] font-semibold text-ink">{{ $title }}</p>
    @if ($description)
        <p class="max-w-sm text-[13px]">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-3">{{ $slot }}</div>
    @endif
</div>
