<div class="mx-auto max-w-md pt-4 sm:pt-12">
    <x-ui.card>
        <h1 class="text-lg">Confirm it is you</h1>
        <p class="mt-1 text-sm text-muted-foreground">Your account page controls how <span class="break-words text-foreground">{{ $user->email }}</span> signs in. It then stays open for {{ \App\Auth\ConfirmedIdentity::MINUTES }} minutes.</p>

        @if (session('google_error'))
            <p role="alert" class="ui-alert mt-5 bg-bad-soft text-bad">{{ session('google_error') }}</p>
        @endif

        @if ($google)
            <x-ui.button variant="secondary" size="lg" class="mt-5 w-full" wire:click="google" wire:loading.attr="disabled" wire:target="google">
                <x-ui.google-logo /> {{ $openGoogle ? 'Sign in to Google' : 'Confirm with Google' }}
            </x-ui.button>
        @endif

        @if ($google && $passwordForm)
            <x-ui.collapsible id="confirm-password" label="Use your password" :open="$errors->any()" class="mt-5 border-t border-border pt-3">
                <div class="pt-3">@include('livewire.confirm-identity-password')</div>
            </x-ui.collapsible>
        @elseif ($passwordForm)
            <div class="mt-5">@include('livewire.confirm-identity-password')</div>
        @endif
    </x-ui.card>
</div>
