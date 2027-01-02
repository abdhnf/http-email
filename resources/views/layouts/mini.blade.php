<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    {{-- Telegram requires this file from its own server, before any other script. --}}
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <script>
        // What the page takes from Telegram: light or dark, and the room its own buttons and the status bar need,
        // which is a lot in fullscreen. wire:navigate removes all attributes of <html> the new page does not have,
        // also the ones of Telegram's script, so they are put back before the next frame is drawn.
        (() => {
            const root = document.documentElement;
            const tg = window.Telegram?.WebApp?.initData ? window.Telegram.WebApp : null;
            const system = matchMedia('(prefers-color-scheme: dark)');
            const set = (name, value) => root.style.getPropertyValue(name) === value || root.style.setProperty(name, value);

            const keep = () => {
                root.classList.toggle('dark', tg ? tg.colorScheme === 'dark' : system.matches);
                if (!tg) return;
                root.classList.toggle('has-tg-back', tg.isVersionAtLeast('6.1'));
                root.classList.toggle('has-tg-main', Boolean(tg.MainButton));
                for (const side of ['top', 'right', 'bottom', 'left']) {
                    set(`--mini-${side}`, `${(tg.safeAreaInset?.[side] ?? 0) + (tg.contentSafeAreaInset?.[side] ?? 0)}px`);
                }
                if (tg.viewportStableHeight) set('--mini-height', `${tg.viewportStableHeight}px`);
            };
            keep();
            new MutationObserver(keep).observe(root, { attributes: true, attributeFilter: ['class', 'style'] });
            if (!tg) return;
            ['themeChanged', 'viewportChanged', 'safeAreaChanged', 'contentSafeAreaChanged', 'fullscreenChanged'].forEach((name) => tg.onEvent(name, keep));
            tg.ready();
            tg.expand();
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/mini.js'])
    @livewireStyles
</head>
<body class="mini">
    {{-- In fullscreen the page scrolls behind Telegram's buttons. This keeps that strip readable. --}}
    <div class="mini-bar" aria-hidden="true"><span>{{ $bar ?? '' }}</span></div>
    <main class="mini-page">
        @if ($split ?? false)
            {{-- Two columns from 1024px. On a smaller screen the list is never visible, so lazy never loads it. --}}
            <div class="mini-split">
                <aside class="mini-aside" aria-label="Conversations">
                    @persist('mini-list')
                        <livewire:mini.inbox aside lazy />
                    @endpersist
                </aside>
                <div class="min-w-0">{{ $slot }}</div>
            </div>
        @else
            {{ $slot }}
        @endif
    </main>
    <x-ui.loading />
    <x-ui.toast />
    @livewireScripts
</body>
</html>
