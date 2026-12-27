<div class="mx-auto max-w-3xl">
    <x-ui.page-header title="Your account" :description="$user->email" />

    <form wire:submit="changePassword">
        <x-ui.card>
            <h2 class="text-base">Password</h2>
            <p class="mt-1 text-sm text-muted-foreground">Changing it signs you out everywhere else.</p>
            {{-- Tells a password manager which account this is. --}}
            <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="a-current" class="ui-label">Current password</label>
                    <input id="a-current" wire:model="current_password" @invalid('current_password') type="password" class="ui-field" autocomplete="current-password" required>
                    <x-ui.error for="current_password" />
                </div>
                <div>
                    <label for="a-new" class="ui-label">New password</label>
                    <input id="a-new" wire:model="new_password" @invalid('new_password', 'a-new-hint') type="password" class="ui-field" autocomplete="new-password" minlength="10" required>
                    <p id="a-new-hint" class="mt-1.5 text-xs text-muted-foreground">At least 10 characters.</p>
                    <x-ui.error for="new_password" />
                </div>
            </div>
            <div class="mt-5 flex justify-end border-t border-border pt-4">
                <x-ui.button type="submit">Change password</x-ui.button>
            </div>
        </x-ui.card>
    </form>

    <form wire:submit="signOutOthers" class="mt-4">
        <x-ui.card>
            <h2 class="text-base">Other devices</h2>
            <p class="mt-1 text-sm text-muted-foreground">Ends your sign-in on every device but this one, for example after using a shared computer.</p>
            <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
            <div class="mt-5 sm:w-1/2 sm:pr-2">
                <label for="a-devices" class="ui-label">Your password</label>
                <input id="a-devices" wire:model="devices_password" @invalid('devices_password') type="password" class="ui-field" autocomplete="current-password" required>
                <x-ui.error for="devices_password" />
            </div>
            <div class="mt-5 flex justify-end border-t border-border pt-4">
                <x-ui.button type="submit" variant="secondary">Sign out other devices</x-ui.button>
            </div>
        </x-ui.card>
    </form>
</div>
