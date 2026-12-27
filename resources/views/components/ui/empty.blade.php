@props(['title', 'description' => null, 'icon' => 'inbox'])

<div {{ $attributes->class('flex flex-col items-center px-6 py-14 text-center') }}>
    <span class="mb-4 grid size-10 place-items-center rounded-lg bg-secondary shadow-button"><x-ui.icon :name="$icon" class="size-5" /></span>
    <p class="text-base text-foreground">{{ $title }}</p>
    @if ($description)
        <p class="mt-1 max-w-sm text-muted-foreground">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
