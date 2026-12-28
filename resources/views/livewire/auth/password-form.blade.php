@if ($captchaMode === 'v3')
    {{-- v3: get a fresh token right before each sign-in, then submit. --}}
    <form class="space-y-4"
          x-data
          x-on:submit.prevent="
            if (! window.grecaptcha || ! window.grecaptcha.execute) { $wire.login(); return }
            grecaptcha.ready(() => grecaptcha.execute(@js($captchaSiteKey), { action: 'login' })
                .then(token => { $wire.captchaToken = token; $wire.login() })
                .catch(() => $wire.login()))">
@else
    <form wire:submit="login" class="space-y-4">
@endif
    @if ($setup)
        <div>
            <label for="name" class="ui-label">Name</label>
            <input wire:model="name" @invalid('name') id="name" type="text" class="ui-field" autocomplete="name" required>
            <x-ui.error for="name" />
        </div>
    @endif

    <div>
        <label for="email" class="ui-label">Email</label>
        <input wire:model="email" @invalid('email') id="email" type="email" class="ui-field" autocomplete="email" required @if (! $google) autofocus @endif>
        <x-ui.error for="email" />
    </div>

    <div>
        <label for="password" class="ui-label">Password</label>
        <input wire:model="password" @invalid('password') id="password" type="password" class="ui-field" autocomplete="{{ $setup ? 'new-password' : 'current-password' }}" required>
        @if ($setup)<p class="mt-1.5 text-xs text-muted-foreground">At least 10 characters.</p>@endif
        <x-ui.error for="password" />
    </div>

    @unless ($setup || $google)
        <label class="flex items-center gap-2 text-sm text-muted-foreground">
            <input wire:model="remember" type="checkbox" class="ui-check"> Keep me signed in for 14 days
        </label>
    @endunless

    @if ($captchaMode === 'v2')
        <div wire:ignore
             x-data="{
                widget: null,
                init() {
                    const render = () => {
                        this.widget = grecaptcha.render(this.$refs.box, {
                            sitekey: @js($captchaSiteKey),
                            theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                            callback: (token) => { this.$wire.captchaToken = token },
                            'expired-callback': () => { this.$wire.captchaToken = '' },
                        })
                    }
                    if (window.grecaptcha && window.grecaptcha.render) { render() } else { window.mrCaptchaRender = render }
                },
             }"
             x-on:captcha-reset.window="if (widget !== null) grecaptcha.reset(widget)">
            <div x-ref="box" class="min-h-[78px]"></div>
        </div>
    @endif
    <x-ui.error for="captcha" class="text-sm" />

    <x-ui.button type="submit" size="lg" class="w-full" wire:loading.attr="disabled">
        <span wire:loading.remove wire:target="login">{{ $setup ? 'Create account' : 'Sign in' }}</span>
        <span wire:loading wire:target="login">Please wait…</span>
    </x-ui.button>

    @if ($captchaMode === 'v3')
        <p class="text-center text-xs text-muted-foreground">
            Protected by reCAPTCHA. Google's
            <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer" class="underline">Privacy Policy</a> and
            <a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer" class="underline">Terms of Service</a> apply.
        </p>
    @endif
</form>
