<div class="grid min-h-screen place-items-center px-4 py-10">
    <x-ui.theme-toggle class="fixed! right-4 top-4 z-10" />

    <main class="ui-enter grid w-full max-w-4xl items-center gap-x-16 gap-y-8 lg:grid-cols-[1fr_24rem]">
        <div class="max-lg:hidden">
            <p class="flex items-center gap-2.5 text-base"><x-ui.logo class="size-8" /> mailroute</p>
            <h1 class="mt-8 text-5xl leading-[1.08] tracking-[-0.03em]">One API for every mail server.</h1>
            <p class="mt-4 max-w-md text-base text-muted-foreground">Send through your own SMTP servers, Resend, SendGrid and Mailgun from a single endpoint, with routing, failover and per-provider limits.</p>
            <p class="mt-6 w-fit break-all rounded-md bg-card px-2.5 py-1.5 font-mono text-xs shadow-button">POST {{ url('/emails') }}</p>
        </div>

        <div>
            <p class="mb-5 flex items-center gap-2 text-base lg:hidden"><x-ui.logo class="size-7" /> mailroute</p>
            <x-ui.card>
            <div class="mb-6">
                <h2 class="text-lg">{{ $setup ? 'Create the admin account' : ($secondStep ? 'Enter your code' : 'Sign in to the dashboard') }}</h2>
                @unless ($secondStep)
                    <p class="mt-1 text-muted-foreground">{{ $setup ? 'No users exist yet. This account manages providers, routes and API keys.' : 'Manage providers, routes and API keys.' }}</p>
                @endunless
            </div>

            @if (session('status'))
                <p role="status" class="ui-well mb-5 text-sm">{{ session('status') }}</p>
            @endif

            @if ($setupLocked)
                <div class="ui-well mb-5 text-sm text-muted-foreground">
                    No admin account exists yet. Open the setup link that contains your <code class="font-mono text-foreground">MAILROUTE_SETUP_TOKEN</code>,
                    or run <code class="font-mono text-foreground">php artisan app:create-admin</code> on the server.
                </div>
            @endif

            @if ($secondStep)
                {{-- One field for both kinds of code; "recovery" only changes the hint and the keyboard. --}}
                <form wire:submit="verifyCode" class="space-y-4" x-data="{ recovery: false }" x-init="$nextTick(() => $refs.code.focus())">
                    <div>
                        <label for="code" class="ui-label" x-text="recovery ? 'Recovery code' : 'Six-digit code'">Six-digit code</label>
                        <input wire:model="code" @invalid('code', 'code-hint') id="code" type="text" class="ui-field font-mono" x-ref="code"
                               inputmode="numeric" :inputmode="recovery ? 'text' : 'numeric'" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="64" required>
                        <p id="code-hint" class="mt-1.5 text-sm text-muted-foreground" x-text="recovery ? 'One of the codes you saved when you turned on two-step verification. Each works once.' : 'From the authenticator app on your phone.'">From the authenticator app on your phone.</p>
                        <x-ui.error for="code" />
                    </div>
                    <x-ui.button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="verifyCode">Sign in</x-ui.button>
                    <div class="flex flex-wrap justify-between gap-2">
                        <x-ui.button variant="ghost" size="sm" x-on:click="recovery = !recovery; $refs.code.focus()"><span x-text="recovery ? 'Use the app instead' : 'Use a recovery code'">Use a recovery code</span></x-ui.button>
                        <x-ui.button variant="ghost" size="sm" wire:click="startOver">Back</x-ui.button>
                    </div>
                </form>
            @else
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
                    <input wire:model="email" @invalid('email') id="email" type="email" class="ui-field" autocomplete="email" required autofocus>
                    <x-ui.error for="email" />
                </div>

                <div>
                    <label for="password" class="ui-label">Password</label>
                    <input wire:model="password" @invalid('password') id="password" type="password" class="ui-field" autocomplete="{{ $setup ? 'new-password' : 'current-password' }}" required>
                    @if ($setup)<p class="mt-1.5 text-xs text-muted-foreground">At least 10 characters.</p>@endif
                    <x-ui.error for="password" />
                </div>

                @unless ($setup)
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
            @endif

            @if ($captchaMode === 'v2')
                <script>window.mrCaptchaOnload = () => window.mrCaptchaRender && window.mrCaptchaRender()</script>
                <script src="https://www.google.com/recaptcha/api.js?onload=mrCaptchaOnload&render=explicit" async defer></script>
            @elseif ($captchaMode === 'v3')
                <script src="https://www.google.com/recaptcha/api.js?render={{ urlencode($captchaSiteKey) }}" async defer></script>
            @endif
            </x-ui.card>
        </div>
    </main>
</div>
