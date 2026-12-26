@props(['title', 'description' => null])

<header class="rz-topbar mb-6">
    <div class="rz-topbar-title">
        <h1 class="whitespace-normal break-words">{{ $title }}</h1>
        @if ($description)
            <p class="rz-topbar-sub max-w-2xl">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="rz-topbar-actions max-sm:justify-start">{{ $actions }}</div>
    @endisset
</header>
