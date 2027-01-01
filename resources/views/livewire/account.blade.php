<div class="mx-auto max-w-3xl">
    <x-ui.page-header title="Your account" :description="$user->email" />

    @if (session('google_error'))
        <p role="alert" class="ui-alert mb-4 bg-bad-soft text-bad">{{ session('google_error') }}</p>
    @endif
    @if ($user->mustSetUpTwoFactor())
        <p class="ui-alert mb-4 bg-warn-soft text-warn">Owners need two-step verification here. Set it up to open the rest of the dashboard.</p>
    @endif

    <x-ui.card class="space-y-6">
        <section>
            <h2 class="text-base">Password</h2>
            <p id="a-new-hint" class="mt-1 text-sm text-muted-foreground">At least 10 characters. Changing it signs you out everywhere else.</p>
            <form wire:submit="changePassword" class="mt-4">
                {{-- Tells a password manager which account this is. --}}
                <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
                <label for="a-new" class="ui-label">New password</label>
                <div class="flex flex-wrap items-center gap-2">
                    <input id="a-new" wire:model="new_password" @invalid('new_password', 'a-new-hint') type="password" class="ui-field h-9 min-w-0 flex-1 basis-56" autocomplete="new-password" minlength="10" required>
                    <x-ui.button type="submit" variant="secondary" class="max-sm:w-full">Change password</x-ui.button>
                </div>
                <x-ui.error for="new_password" />
            </form>
        </section>

        @if ($googleLogin)
            <section id="google" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4 border-t border-border pt-6">
                <div class="min-w-0 flex-1 basis-72">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="text-base">Google</h2>
                        <x-ui.badge :tone="$user->google_id ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $user->google_id ? 'Connected' : 'Not connected' }}</x-ui.badge>
                    </div>
                    @if ($user->google_id)
                        <p class="mt-1 text-sm text-muted-foreground">You can sign in with <span class="break-words text-foreground">{{ $user->google_email }}</span>.{{ $passwordLogin ? '' : ' It is the only way to sign in here, so it stays connected.' }}</p>
                    @else
                        <p class="mt-1 text-sm text-muted-foreground">Sign in with your Google account. Its address may differ from the one here.</p>
                    @endif
                </div>
                @if (! $user->google_id)
                    <x-ui.button variant="secondary" wire:click="connectGoogle" wire:loading.attr="disabled" wire:target="connectGoogle" class="max-sm:w-full"><x-ui.google-logo /> Connect Google</x-ui.button>
                @elseif ($passwordLogin)
                    <x-ui.button variant="danger" wire:click="disconnectGoogle" wire:confirm="Disconnect this Google account? You then sign in with your password." class="max-sm:w-full">Disconnect</x-ui.button>
                @endif
            </section>
        @endif

        {{-- A connection stays visible while the Mini App is off, so that it can always be removed. --}}
        @if ($miniApp || $telegram)
            <section id="telegram" class="border-t border-border pt-6" @if ($telegramLink) wire:poll.5s @endif>
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
                    <div class="min-w-0 flex-1 basis-72">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h2 class="text-base">Telegram</h2>
                            <x-ui.badge :tone="$telegram && $telegramWorks ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $telegram && $telegramWorks ? 'Connected' : 'Not connected' }}</x-ui.badge>
                        </div>
                        @if ($telegram && ! $telegramWorks)
                            <p class="mt-1 text-sm text-muted-foreground"><span class="break-words text-foreground">{{ $telegram->label() }}</span> was connected through a bot that is no longer used here. Connect again.</p>
                        @elseif ($telegram)
                            <p class="mt-1 text-sm text-muted-foreground"><span class="break-words text-foreground">{{ $telegram->label() }}</span> can read your mail in the Mini App. {{ $telegram->last_used_at ? 'Last opened '.$telegram->last_used_at->diffForHumans().'.' : 'Not opened yet.' }}</p>
                        @else
                            <p class="mt-1 text-sm text-muted-foreground">Read your mail in Telegram, in a Mini App that opens without a password.</p>
                        @endif
                    </div>
                    @if ($telegram)
                        <x-ui.button variant="danger" wire:click="disconnectTelegram" wire:confirm="Disconnect this Telegram account? It can then no longer open your mail." class="max-sm:w-full">Disconnect</x-ui.button>
                    @endif
                    @if ($miniApp && ! ($telegram && $telegramWorks) && ! $telegramLink)
                        <x-ui.button variant="secondary" wire:click="connectTelegram" wire:loading.attr="disabled" wire:target="connectTelegram" class="max-sm:w-full">Connect Telegram</x-ui.button>
                    @endif
                </div>

                @if ($telegramLink)
                    <div class="mt-5 grid gap-6 sm:grid-cols-[auto_1fr]" x-data x-init="$el.scrollIntoView({ block: 'nearest' })">
                        <div class="w-fit rounded-lg border border-border bg-white p-2 *:size-44" role="img" aria-label="QR code that opens the Mini App. The button beside it does the same.">{!! $telegramQr !!}</div>
                        <div class="min-w-0 space-y-4 self-center text-sm">
                            <p>Scan the code with the camera of the phone that has Telegram, or open it on this device. Telegram then asks you to confirm.</p>
                            <a href="{{ $telegramLink }}" target="_blank" rel="noopener noreferrer" class="ui-btn ui-btn--primary max-sm:w-full">Open Telegram</a>
                            <p class="text-muted-foreground">Works once, until {{ \Illuminate\Support\Carbon::createFromTimestamp($telegramLinkUntil, config('app.timezone'))->format('H:i') }} {{ config('app.timezone') }}. Do not share it: whoever opens it gets your inbox.</p>
                        </div>
                    </div>
                @endif
            </section>
        @endif

        <section id="two-step" class="border-t border-border pt-6">
            <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
                <div class="min-w-0 flex-1 basis-72">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="text-base">Two-step verification</h2>
                        <x-ui.badge :tone="$user->hasTwoFactor() ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $user->hasTwoFactor() ? 'On' : 'Off' }}</x-ui.badge>
                    </div>
                    <p class="mt-1 text-sm text-muted-foreground">Signing in also needs a code from an authenticator app on your phone, so a stolen password is not enough.</p>
                </div>
                @if (! $user->hasTwoFactor() && ! $settingUp)
                    <x-ui.button wire:click="startTwoFactor" wire:loading.attr="disabled" wire:target="startTwoFactor" class="max-sm:w-full">Set up</x-ui.button>
                @endif
            </div>

            @if ($recoveryCodes)
                <div class="mt-5" x-data x-init="$el.scrollIntoView({ block: 'nearest' })">
                    <h3 class="text-sm">Save your recovery codes</h3>
                    <p class="mt-1 text-sm text-muted-foreground">This is the only time they are shown. Each one signs you in once when you do not have your phone. Keep them somewhere other than your phone.</p>
                    <ul class="ui-well mt-3 grid grid-cols-1 gap-x-6 gap-y-1.5 font-mono text-sm sm:grid-cols-2">
                        @foreach ($recoveryCodes as $recoveryCode)
                            <li>{{ $recoveryCode }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-4 flex flex-wrap justify-end gap-2">
                        <x-ui.copy js="{{ Js::from(implode(PHP_EOL, $recoveryCodes)) }}" class="mr-auto" />
                        <x-ui.button wire:click="hideRecoveryCodes">I saved them</x-ui.button>
                    </div>
                </div>
            @elseif ($settingUp)
                {{-- With a touch keyboard the code would be covered, so it only takes the focus with a mouse. --}}
                <form wire:submit="confirmTwoFactor" class="mt-5" x-data x-init="matchMedia('(pointer: fine)').matches && $nextTick(() => $refs.code.focus())">
                    <div class="grid gap-6 sm:grid-cols-[auto_1fr]">
                        {{-- White in both themes: many scanners cannot read an inverted code. --}}
                        <div class="w-fit rounded-lg border border-border bg-white p-2 *:size-44" role="img" aria-label="QR code for your authenticator app. The key beside it does the same.">{!! $qrCode !!}</div>
                        <div class="min-w-0 space-y-4">
                            <div>
                                <p class="text-sm">1. Scan the code with an authenticator app, or enter this key:</p>
                                <p class="mt-1.5 rounded-md bg-muted px-3 py-2 font-mono text-sm">{{ implode(' ', str_split($user->two_factor_secret, 4)) }}</p>
                            </div>
                            <div>
                                <label for="a-code" class="ui-label">2. Enter the six-digit code the app shows</label>
                                <input id="a-code" x-ref="code" wire:model="code" @invalid('code') type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="64" class="ui-field font-mono sm:max-w-48" required>
                                <x-ui.error for="code" />
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end gap-2">
                        <x-ui.button variant="secondary" wire:click="cancelTwoFactor">Cancel</x-ui.button>
                        <x-ui.button type="submit">Turn on</x-ui.button>
                    </div>
                </form>
            @elseif ($user->hasTwoFactor())
                @php $left = count($user->two_factor_recovery_codes ?? []); @endphp
                <form wire:submit="replaceRecoveryCodes" class="mt-4">
                    <p @class(['text-sm', 'text-warn' => $left <= 3, 'text-muted-foreground' => $left > 3])>{{ $left }} unused recovery {{ str('code')->plural($left) }} left. To replace them{{ $user->twoFactorRequired() ? '' : ', or to turn this off' }}, enter a code.</p>
                    <label for="a-code" class="ui-label mt-4">Code from the app, or a recovery code</label>
                    <div class="flex flex-wrap items-center gap-2">
                        <input id="a-code" wire:model="code" @invalid('code') type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="64" class="ui-field h-9 min-w-0 flex-1 basis-56 font-mono" required>
                        <x-ui.button type="submit" variant="secondary" class="max-sm:w-full">New recovery codes</x-ui.button>
                        @unless ($user->twoFactorRequired())
                            <x-ui.button variant="danger" wire:click="turnOffTwoFactor" wire:confirm="Turn off two-step verification? A code is then no longer needed to sign in." class="max-sm:w-full">Turn off</x-ui.button>
                        @endunless
                    </div>
                    <x-ui.error for="code" />
                </form>
            @endif
        </section>

        <section class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4 border-t border-border pt-6">
            <div class="min-w-0 flex-1 basis-72">
                <h2 class="text-base">Other devices</h2>
                <p class="mt-1 text-sm text-muted-foreground">Ends your sign-in on every device but this one, for example after using a shared computer.{{ $telegram ? ' The connected Telegram account can still open your mail; disconnect it above to stop that.' : '' }}</p>
            </div>
            <x-ui.button variant="secondary" wire:click="signOutOthers" wire:confirm="Sign out on every other device?" class="max-sm:w-full">Sign out other devices</x-ui.button>
        </section>
    </x-ui.card>
</div>
