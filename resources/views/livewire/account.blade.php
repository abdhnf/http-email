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

    @if (session('google_error'))
        <p role="alert" class="ui-alert mt-4 bg-bad-soft text-bad">{{ session('google_error') }}</p>
    @endif

    @if ($googleLogin)
        <form wire:submit="connectGoogle" class="mt-4">
            <x-ui.card id="google">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 basis-72">
                        <h2 class="text-base">Google</h2>
                        @if ($user->google_id)
                            <p class="mt-1 text-sm text-muted-foreground">You can sign in with the Google account <span class="break-all text-foreground">{{ $user->google_email }}</span>.</p>
                        @else
                            <p class="mt-1 text-sm text-muted-foreground">Connect your Google account to sign in with it. Its address may differ from the one here.</p>
                        @endif
                    </div>
                    <x-ui.badge :tone="$user->google_id ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $user->google_id ? 'Connected' : 'Not connected' }}</x-ui.badge>
                </div>
                @if ($user->google_id)
                    <div class="mt-5 flex justify-end border-t border-border pt-4">
                        @if ($passwordLogin)
                            <x-ui.button variant="ghost" wire:click="disconnectGoogle" wire:confirm="Disconnect this Google account? You then sign in with your password." class="text-bad">Disconnect</x-ui.button>
                        @else
                            <p class="mr-auto text-sm text-muted-foreground">Google is the only way to sign in here, so it stays connected.</p>
                        @endif
                    </div>
                @else
                    <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
                    <div class="mt-5 sm:w-1/2 sm:pr-2">
                        <label for="a-google-password" class="ui-label">Your password</label>
                        <input id="a-google-password" wire:model="google_password" @invalid('google_password') type="password" class="ui-field" autocomplete="current-password" required>
                        <x-ui.error for="google_password" />
                    </div>
                    <div class="mt-5 flex justify-end border-t border-border pt-4">
                        <x-ui.button type="submit" variant="secondary"><x-ui.google-logo /> Connect Google</x-ui.button>
                    </div>
                @endif
            </x-ui.card>
        </form>
    @endif

    <x-ui.card id="two-step" class="mt-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 basis-72">
                <h2 class="text-base">Two-step verification</h2>
                <p class="mt-1 text-sm text-muted-foreground">Signing in then also needs a code from an authenticator app on your phone, so a stolen password is not enough.</p>
            </div>
            <x-ui.badge :tone="$user->hasTwoFactor() ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $user->hasTwoFactor() ? 'On' : 'Off' }}</x-ui.badge>
        </div>

        @if ($user->mustSetUpTwoFactor())
            <p class="ui-alert mt-4 bg-warn-soft text-warn">Owners need two-step verification here. Set it up to open the rest of the dashboard.</p>
        @endif

        @if ($recoveryCodes)
            <div class="mt-5" x-data x-init="$el.scrollIntoView({ block: 'nearest' })">
                <h3 class="text-sm">Save your recovery codes</h3>
                <p class="mt-1 text-sm text-muted-foreground">This is the only time they are shown. Each one signs you in once when you do not have your phone. Keep them somewhere other than your phone.</p>
                <ul class="ui-well mt-3 grid grid-cols-1 gap-x-6 gap-y-1.5 font-mono text-sm sm:grid-cols-2">
                    @foreach ($recoveryCodes as $recoveryCode)
                        <li>{{ $recoveryCode }}</li>
                    @endforeach
                </ul>
                <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-border pt-4">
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
                <div class="mt-5 flex justify-end gap-2 border-t border-border pt-4">
                    <x-ui.button variant="secondary" wire:click="cancelTwoFactor">Cancel</x-ui.button>
                    <x-ui.button type="submit">Turn on</x-ui.button>
                </div>
            </form>
        @elseif ($user->hasTwoFactor())
            @php $left = count($user->two_factor_recovery_codes ?? []); @endphp
            <form wire:submit="replaceRecoveryCodes" class="mt-5">
                <p @class(['text-sm', 'text-warn' => $left <= 3, 'text-muted-foreground' => $left > 3])>{{ $left }} unused recovery {{ str('code')->plural($left) }} left. To replace them{{ $user->twoFactorRequired() ? '' : ', or to turn this off' }}, enter your password and a code.</p>
                <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="a-2fa-password" class="ui-label">Your password</label>
                        <input id="a-2fa-password" wire:model="two_factor_password" @invalid('two_factor_password') type="password" class="ui-field" autocomplete="current-password" required>
                        <x-ui.error for="two_factor_password" />
                    </div>
                    <div>
                        <label for="a-code" class="ui-label">Code from the app, or a recovery code</label>
                        <input id="a-code" wire:model="code" @invalid('code') type="text" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="64" class="ui-field font-mono" required>
                        <x-ui.error for="code" />
                    </div>
                </div>
                <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                    @unless ($user->twoFactorRequired())
                        <x-ui.button variant="ghost" wire:click="turnOffTwoFactor" wire:confirm="Turn off two-step verification? Your password alone will be enough to sign in." class="mr-auto text-bad">Turn off</x-ui.button>
                    @endunless
                    <x-ui.button type="submit" variant="secondary">New recovery codes</x-ui.button>
                </div>
            </form>
        @else
            <form wire:submit="startTwoFactor" class="mt-5">
                <input type="text" autocomplete="username" value="{{ $user->email }}" readonly hidden>
                <div class="sm:w-1/2 sm:pr-2">
                    <label for="a-2fa-password" class="ui-label">Your password</label>
                    <input id="a-2fa-password" wire:model="two_factor_password" @invalid('two_factor_password') type="password" class="ui-field" autocomplete="current-password" required>
                    <x-ui.error for="two_factor_password" />
                </div>
                <div class="mt-5 flex justify-end border-t border-border pt-4">
                    <x-ui.button type="submit">Set up</x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.card>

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
