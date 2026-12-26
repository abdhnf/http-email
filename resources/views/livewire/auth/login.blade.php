<div class="rz-auth-body">
    <x-ui.theme-toggle class="fixed! right-5 top-5 z-10" />

    <div class="rz-auth-shell">
        <div class="rz-auth-hero panel-gradient">
            <p class="flex items-center gap-2.5 text-[17px] font-bold"><x-ui.logo class="size-9" /> mailroute</p>
            <h1>One API for every mail server.</h1>
            <p>Send through your own SMTP servers, Resend, SendGrid and Mailgun from a single endpoint, with routing, failover and per-provider limits.</p>
            <p class="font-mono text-[13px]">POST {{ url('/emails') }}</p>
        </div>

        <div class="rz-auth-panel">
            <p class="mb-6 flex items-center gap-2 text-[17px] font-bold lg:hidden"><x-ui.logo class="size-7" /> mailroute</p>
            <div class="rz-auth-head">
                <h2 class="font-semibold">{{ $setup ? 'Create the admin account' : 'Sign in to the dashboard' }}</h2>
                <p>{{ $setup ? 'No users exist yet. This account manages providers, routes and API keys.' : 'Manage providers, routes and API keys.' }}</p>
            </div>

            @if ($setupLocked)
                <div class="rz-well mb-5 text-[13px] leading-relaxed text-muted">
                    No admin account exists yet. Open the setup link that contains your <code class="font-mono text-ink">MAILROUTE_SETUP_TOKEN</code>,
                    or run <code class="font-mono text-ink">php artisan app:create-admin</code> on the server.
                </div>
            @endif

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
                        <label for="name" class="form-label">Name</label>
                        <input wire:model="name" id="name" type="text" class="form-control" autocomplete="name" required>
                        @error('name') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div>
                    <label for="email" class="form-label">Email</label>
                    <input wire:model="email" id="email" type="email" class="form-control" autocomplete="email" required autofocus>
                    @error('email') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="form-label">Password</label>
                    <input wire:model="password" id="password" type="password" class="form-control" autocomplete="{{ $setup ? 'new-password' : 'current-password' }}" required>
                    @if ($setup)<p class="mt-1.5 text-[12px] text-muted">At least 10 characters.</p>@endif
                    @error('password') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>

                @unless ($setup)
                    <label class="flex items-center gap-2 text-sm text-muted">
                        <input wire:model="remember" type="checkbox" class="form-check-input"> Keep me signed in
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
                @error('captcha') <p class="text-[13px] text-bad">{{ $message }}</p> @enderror

                <x-ui.button type="submit" size="lg" class="w-full" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="login">{{ $setup ? 'Create account' : 'Sign in' }}</span>
                    <span wire:loading wire:target="login">Please wait…</span>
                </x-ui.button>

                @if ($captchaMode === 'v3')
                    <p class="text-center text-[11.5px] leading-relaxed text-muted">
                        Protected by reCAPTCHA. Google's
                        <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer" class="underline">Privacy Policy</a> and
                        <a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer" class="underline">Terms of Service</a> apply.
                    </p>
                @endif
            </form>

            @if ($captchaMode === 'v2')
                <script>window.mrCaptchaOnload = () => window.mrCaptchaRender && window.mrCaptchaRender()</script>
                <script src="https://www.google.com/recaptcha/api.js?onload=mrCaptchaOnload&render=explicit" async defer></script>
            @elseif ($captchaMode === 'v3')
                <script src="https://www.google.com/recaptcha/api.js?render={{ urlencode($captchaSiteKey) }}" async defer></script>
            @endif
        </div>
    </div>
</div>
