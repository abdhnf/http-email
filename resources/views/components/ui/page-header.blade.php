@props(['title', 'description' => null])

<header class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div class="min-w-0">
        <h1 class="break-words text-2xl leading-8 tracking-[-0.01em]">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1 max-w-2xl text-muted-foreground">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</header>
