@php
    // What each screen says: title, explanation, and whether closing and opening again is the way on.
    $messages = [
        'off' => ['The Mini App is off', 'An owner can turn it on in mailroute, under Settings.', false],
        'outside' => ['Open this in Telegram', 'This page only works inside Telegram, opened from the bot. If you are in Telegram, check your connection and open it again.', false],
        'outdated' => ['Update Telegram', 'This version of Telegram cannot prove who you are. Install the newest version, then open the Mini App again.', false],
        'refused' => ['Telegram did not confirm who you are', 'Close this and open it again from the bot. If that does not help, an owner has to check the bot token in mailroute.', true],
        'expired' => ['Open the Mini App again', 'This start was used already or is too old. Close it and open it again from the bot. If you keep seeing this, Telegram may be blocking cookies for this page.', true],
        'unconnected' => ['This Telegram account is not connected', 'Open mailroute in your browser, go to Your account and choose Connect Telegram.', false],
        'link-expired' => ['This link no longer works', 'A link works once, for '.\App\MiniApp\AccountLinks::MINUTES.' minutes. Create a new one in mailroute, under Your account.', false],
        'taken' => ['This Telegram account is connected to somebody else', 'It belongs to another user of mailroute. They can disconnect it under Your account.', false],
        'inactive' => ['Your account is not active', 'Ask somebody who manages users in mailroute to activate it.', false],
        'no-access' => ['Your role has nothing to open here', 'Ask somebody who manages users in mailroute for a role that can open the inbox.', false],
        'two-step-missing' => ['Set up two-step verification first', 'Owners need it here. Open mailroute in your browser and go to Your account.', false],
    ];
@endphp
<div class="mini-center" x-data="miniStart">
    @if ($screen === 'starting')
        <p role="status" class="text-center text-muted-foreground">Opening mailroute…</p>
        <noscript><p class="text-center">This page needs JavaScript.</p></noscript>
    @elseif ($screen === 'link')
        <h1 class="text-xl leading-tight">Connect this Telegram account?</h1>
        <p class="mt-2 text-muted-foreground">It can then read your mail without a password.</p>
        <x-ui.card class="mt-5">
            <dl class="space-y-4">
                <div>
                    <dt class="text-sm text-muted-foreground">mailroute account</dt>
                    <dd class="break-words">{{ $linking->name }}<span class="block text-sm text-muted-foreground">{{ $linking->email }}</span></dd>
                </div>
                <div class="border-t border-border pt-4">
                    <dt class="text-sm text-muted-foreground">Telegram account</dt>
                    <dd class="break-words">{{ $visitor['name'] }}@if ($visitor['username'])<span class="block text-sm text-muted-foreground">{{ '@'.$visitor['username'] }}</span>@endif</dd>
                </div>
            </dl>
        </x-ui.card>
        <p class="mt-4 text-sm text-muted-foreground">Only continue if you started this yourself, from Your account in mailroute.</p>
        <div class="mt-5 space-y-2">
            <x-ui.button size="lg" class="w-full" x-on:click="connect" wire:loading.attr="disabled" wire:target="connect">Connect</x-ui.button>
            <x-ui.button size="lg" variant="secondary" class="w-full" x-on:click="close">Cancel</x-ui.button>
        </div>
    @elseif ($screen === 'code')
        <h1 class="text-xl leading-tight">Enter your code</h1>
        <p class="mt-2 text-muted-foreground">Your account uses two-step verification. This device is then remembered for {{ \App\MiniApp\TrustedDevices::DAYS }} days, if your Telegram can store that.</p>
        <form x-on:submit.prevent="verify" class="mt-5 space-y-4">
            <div>
                <label for="m-code" class="ui-label">Six-digit code, or a recovery code</label>
                <input id="m-code" wire:model="code" @invalid('code') type="text" class="ui-field font-mono" autocomplete="one-time-code" autocapitalize="none" spellcheck="false" maxlength="64" required>
                <x-ui.error for="code" />
            </div>
            <x-ui.button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="verifyCode">Continue</x-ui.button>
        </form>
    @else
        <div role="alert">
            <h1 class="text-xl leading-tight">{{ $messages[$screen][0] }}</h1>
            <p class="mt-2 text-muted-foreground">{{ $messages[$screen][1] }}</p>
        </div>
        @if ($messages[$screen][2])
            <x-ui.button size="lg" variant="secondary" class="mt-5 w-full" x-on:click="close">Close</x-ui.button>
        @elseif ($screen === 'outside' && $bot)
            <a href="{{ $bot }}" class="ui-btn ui-btn--primary ui-btn--lg mt-5 w-full">Open in Telegram</a>
            {{-- Somebody who signed in through Telegram in this same browser cannot reach the sign-in page otherwise. --}}
            @if (\App\MiniApp\MiniApp::sessionIsOurs())
                <form method="POST" action="{{ route('logout') }}" class="mt-2">@csrf<x-ui.button type="submit" size="lg" variant="secondary" class="w-full">Sign in to the dashboard</x-ui.button></form>
            @endif
        @endif
    @endif
</div>
