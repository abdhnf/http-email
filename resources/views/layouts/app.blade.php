<!DOCTYPE html>
<html lang="en" data-palette="{{ config('mailroute.palette') }}">
<head>
    @include('layouts.head')
</head>
<body class="rz-has-mobile-dock min-h-screen" x-data="{ nav: false }" x-on:keydown.escape.window="nav = false">
    <a href="#content" class="btn btn-primary fixed left-3 top-3 z-[1100] -translate-y-20 focus:translate-y-0">Skip to content</a>

    @php
        $user = auth()->user();
        // Short label for the rail, icon, then the pages: route, label, icon, permission.
        $sections = collect([
            ['Overview', 'home', [['dashboard', 'Overview', 'home', 'view_dashboard']]],
            ['Emails', 'mail', [['emails', 'Emails', 'mail', 'view_emails']]],
            ['Send', 'send', [['compose', 'Send email', 'send', 'send_emails']]],
            ['Inbox', 'inbox', [
                ['inbox', 'Inbox', 'inbox', 'view_inbox'],
                ['mailboxes', 'Mailboxes', 'at', 'manage_mailboxes'],
            ]],
            ['Delivery', 'route', [
                ['providers', 'Providers', 'server', 'manage_providers'],
                ['routing', 'Routing', 'route', 'manage_routing'],
                ['keys', 'API keys', 'key', 'manage_api_keys'],
                ['docs', 'API docs', 'book', null],
            ]],
            ['Audience', 'contact-card', [
                ['contacts', 'Contacts', 'contact-card', 'view_contacts'],
                ['templates', 'Templates', 'template', 'view_templates'],
                ['broadcasts', 'Broadcasts', 'broadcast', 'view_broadcasts'],
            ]],
            ['Admin', 'settings', [
                ['users', 'Users', 'users', 'manage_users'],
                ['roles', 'Roles', 'shield', 'manage_roles'],
                ['settings', 'Settings', 'settings', 'manage_settings'],
            ]],
        ])->map(function (array $section) use ($user) {
            $pages = collect($section[2])
                ->filter(fn ($p) => $p[3] === null || $user->can($p[3]))
                ->map(fn ($p) => ['url' => route($p[0]), 'label' => $p[1], 'icon' => $p[2], 'name' => $p[0], 'active' => request()->routeIs($p[0], $p[0].'.*')])
                ->values();

            return ['label' => $section[0], 'icon' => $section[1], 'pages' => $pages, 'active' => $pages->contains('active', true)];
        })->filter(fn ($s) => $s['pages']->isNotEmpty())->values();

        $current = $sections->firstWhere('active', true);
        $dock = $sections->whereIn('label', ['Overview', 'Emails', 'Inbox', 'Send'])->values();
    @endphp

    <div class="rz-app">
        {{-- Desktop: icon rail, with the pages of a section in a flyout --}}
        <div class="rz-rail-col rz-rail-col--labels">
            <nav class="rz-rail" aria-label="Main">
                <a class="rz-rail-brand" href="{{ route('home') }}" wire:navigate aria-label="mailroute"><x-ui.logo class="size-10 rounded-full" /></a>
                <div class="rz-rail-top">
                    @foreach ($sections as $section)
                        <div class="rz-rail-group" x-data x-on:keydown.escape="document.activeElement.blur()">
                            <a @class(['rz-rail-item', 'is-active' => $section['active']]) href="{{ $section['pages'][0]['url'] }}" wire:navigate
                               @if ($section['active']) aria-current="{{ $section['pages']->count() > 1 ? 'true' : 'page' }}" @endif>
                                <x-ui.icon :name="$section['icon']" />
                                <span class="rz-rail-label">{{ $section['label'] }}</span>
                            </a>
                            @if ($section['pages']->count() > 1)
                                <div class="rz-rail-flyout">
                                    <div class="rz-rail-flyout-title">{{ $section['label'] }}</div>
                                    @foreach ($section['pages'] as $page)
                                        <a href="{{ $page['url'] }}" wire:navigate @class(['is-active' => $page['active']]) @if ($page['active']) aria-current="page" @endif>
                                            <x-ui.icon :name="$page['icon']" class="size-4" /> {{ $page['label'] }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </nav>

            <div class="rz-rail rz-rail--account mt-auto">
                <div class="rz-rail-group" x-data="{ open: false }" :class="open && 'is-flyout-open'" x-on:click.outside="open = false" x-on:keydown.escape="open = false; document.activeElement.blur()">
                    <button type="button" class="rz-rail-item" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ $user->initials() }}, account of {{ $user->name }}">
                        <span class="rz-avatar rz-avatar--sm" aria-hidden="true">{{ $user->initials() }}</span>
                    </button>
                    <div class="rz-rail-flyout rz-rail-flyout--up">
                        <div class="px-3 pb-2 pt-1.5">
                            <p class="truncate text-[13.5px] font-semibold text-ink">{{ $user->name }}</p>
                            <p class="truncate text-[12px] text-muted">{{ $user->role?->name ?? 'No role' }}</p>
                        </div>
                        <button type="button" x-data x-on:click="window.mailroute.theme.set(!window.mailroute.theme.isDark())">
                            <x-ui.icon name="moon" class="size-4 dark:hidden" /><x-ui.icon name="sun" class="hidden size-4 dark:block" />
                            <span class="dark:hidden">Dark mode</span><span class="hidden dark:inline">Light mode</span>
                        </button>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><x-ui.icon name="logout" class="size-4" /> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Phones: brand bar on top, dock at the bottom, everything else in a drawer --}}
        <div class="flex items-center gap-3 lg:hidden">
            <button type="button" x-on:click="nav = true" :aria-expanded="nav" class="rz-icon-btn max-md:hidden" aria-label="Menu"><x-ui.icon name="menu" /></button>
            <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-2 text-[17px] font-bold tracking-tight"><x-ui.logo class="size-7" /> mailroute</a>
            <x-ui.theme-toggle class="ml-auto" />
        </div>

        <main id="content" tabindex="-1" class="rz-main block pb-10 max-lg:pb-24">
            @if ($current && $current['pages']->count() > 1)
                <nav class="rz-subnav mb-5 w-fit" aria-label="{{ $current['label'] }}">
                    @foreach ($current['pages'] as $page)
                        <a href="{{ $page['url'] }}" wire:navigate @class(['is-active' => $page['active']]) @if ($page['active']) aria-current="page" x-init="$el.scrollIntoView({ block: 'nearest', inline: 'center' })" x-data @endif>{{ $page['label'] }}</a>
                    @endforeach
                </nav>
            @endif

            {{ $slot }}
        </main>
    </div>

    <nav class="rz-mobile-dock" aria-label="Shortcuts" style="grid-template-columns: repeat({{ $dock->count() + 1 }}, minmax(0, 1fr))">
        @foreach ($dock as $section)
            <a href="{{ $section['pages'][0]['url'] }}" wire:navigate @class(['is-active' => $section['active']]) @if ($section['active']) aria-current="true" @endif>
                <x-ui.icon :name="$section['icon']" /> {{ $section['label'] }}
            </a>
        @endforeach
        <button type="button" x-on:click="nav = true" :aria-expanded="nav" @class(['is-active' => $current && ! $dock->contains('label', $current['label'])])><x-ui.icon name="menu" /> Menu</button>
    </nav>

    <div x-show="nav" x-cloak class="fixed inset-0 z-[1080] lg:hidden" x-trap.inert.noscroll="nav">
        <div x-show="nav" x-transition.opacity class="rz-sheet-backdrop" x-on:click="nav = false"></div>
        <aside x-show="nav" x-transition:enter="transition-transform duration-200" x-transition:enter-start="-translate-x-full" x-transition:leave="transition-transform duration-200" x-transition:leave-end="-translate-x-full"
               class="rz-sidebar absolute inset-y-0 left-0 w-[280px]" role="dialog" aria-modal="true" aria-label="Menu">
            <div class="flex items-center justify-between">
                <span class="flex items-center gap-2 px-2 text-[17px] font-bold tracking-tight text-ink"><x-ui.logo class="size-7" /> mailroute</span>
                <button type="button" x-on:click="nav = false" class="rz-theme-dialog-close size-11" aria-label="Close menu"><x-ui.icon name="x" /></button>
            </div>
            <nav class="rz-nav" aria-label="All pages">
                @foreach ($sections as $section)
                    @if ($section['pages']->count() > 1)<p class="rz-nav-label">{{ $section['label'] }}</p>@endif
                    @foreach ($section['pages'] as $page)
                        <a href="{{ $page['url'] }}" wire:navigate @class(['nav-link min-h-11', 'active' => $page['active']]) @if ($page['active']) aria-current="page" @endif><x-ui.icon :name="$page['icon']" /> {{ $page['label'] }}</a>
                    @endforeach
                @endforeach
            </nav>
            <div class="rz-sidebar-footer">
                <div class="rz-user-card">
                    <span class="rz-avatar" aria-hidden="true">{{ $user->initials() }}</span>
                    <span class="rz-user-card-meta flex-1"><strong>{{ $user->name }}</strong><small>{{ $user->role?->name ?? 'No role' }}</small></span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rz-theme-dialog-close size-11" aria-label="Sign out"><x-ui.icon name="logout" /></button>
                    </form>
                </div>
            </div>
        </aside>
    </div>

    <x-ui.loading />
    <x-ui.toast />
    @livewireScripts
</body>
</html>
