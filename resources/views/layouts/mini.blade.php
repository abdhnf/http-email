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
        // The theme is the one of Telegram, not the one chosen in the dashboard.
        (() => {
            const tg = window.Telegram?.WebApp;
            const inTelegram = Boolean(tg?.initData);
            const system = matchMedia('(prefers-color-scheme: dark)');
            const paint = () => document.documentElement.classList.toggle('dark', inTelegram ? tg.colorScheme === 'dark' : system.matches);
            paint();
            document.addEventListener('livewire:navigated', paint);
            if (!inTelegram) return;
            tg.ready();
            tg.expand();
            tg.onEvent('themeChanged', paint);
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/mini.js'])
    @livewireStyles
</head>
<body class="mini">
    <main class="mini-page">{{ $slot }}</main>
    <x-ui.loading />
    <x-ui.toast />
    @livewireScripts
</body>
</html>
