<form wire:submit="confirm" class="space-y-4">
    {{-- Tells a password manager which account this is. --}}
    <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
    <div>
        <label for="c-password" class="ui-label">Password</label>
        <input id="c-password" wire:model="password" @invalid('password') type="password" class="ui-field" autocomplete="current-password" required @if (! $google) autofocus @endif>
        <x-ui.error for="password" />
    </div>
    <x-ui.button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="confirm">Continue</x-ui.button>
</form>
