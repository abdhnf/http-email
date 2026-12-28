@props(['user'])

{{-- The name always stands beside it, so it is hidden from screen readers. Without a photo, or when it does not load: the initials. --}}
<span {{ $attributes->class('ui-avatar') }} aria-hidden="true">
    {{ $user->initials() }}
    @if ($user->google_photo)
        <img src="{{ $user->google_photo }}" alt="" width="40" height="40" referrerpolicy="no-referrer" onerror="this.remove()">
    @endif
</span>
