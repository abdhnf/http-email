<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.head')
</head>
<body class="min-h-screen" x-data="{ nav: false }" x-on:keydown.escape.window="nav = false">
    <a href="#content" class="ui-btn ui-btn--primary fixed left-3 top-3 z-[1100] -translate-y-20 focus:translate-y-0">Skip to content</a>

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
                ['inbox-health', 'Health', 'check-circle', 'manage_mailboxes'],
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

    <div class="ui-shell">
        {{-- Desktop: icon rail, with the pages of a section in a menu beside it --}}
        <div class="ui-rail-col">
            <nav class="ui-rail" aria-label="Main">
                <a class="ui-rail-item" href="{{ route('home') }}" wire:navigate aria-label="mailroute"><x-ui.logo class="size-9! rounded-full" /></a>
                @foreach ($sections as $section)
                    <div class="ui-rail-group" x-data x-on:keydown.escape="document.activeElement.blur()">
                        <a @class(['ui-rail-item', 'is-active' => $section['active']]) href="{{ $section['pages'][0]['url'] }}" wire:navigate
                           @if ($section['active']) aria-current="{{ $section['pages']->count() > 1 ? 'true' : 'page' }}" @endif>
                            <x-ui.icon :name="$section['icon']" />
                            <span>{{ $section['label'] }}</span>
                            @if ($section['label'] === 'Inbox' && $user->can('view_inbox'))<livewire:inbox.unread key="unread-rail" />@endif
                        </a>
                        @if ($section['pages']->count() > 1)
                            <div class="ui-rail-menu ui-menu">
                                <p class="ui-menu-label">{{ $section['label'] }}</p>
                                @foreach ($section['pages'] as $page)
                                    <a href="{{ $page['url'] }}" wire:navigate @class(['is-active' => $page['active']]) @if ($page['active']) aria-current="page" @endif>
                                        <x-ui.icon :name="$page['icon']" /> {{ $page['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </nav>

            <div class="ui-rail ui-rail--account mt-auto">
                <div class="ui-rail-group" x-data="{ open: false }" :class="open && 'is-open'" x-on:click.outside="open = false" x-on:keydown.escape="open = false; document.activeElement.blur()">
                    <button type="button" class="ui-rail-item" x-on:click="open = !open" :aria-expanded="open" aria-label="{{ $user->initials() }}, account of {{ $user->name }}">
                        <span class="ui-avatar size-10" aria-hidden="true">{{ $user->initials() }}</span>
                    </button>
                    <div class="ui-rail-menu ui-rail-menu--up ui-menu">
                        <div class="max-w-60 px-2 py-1.5">
                            <p class="truncate">{{ $user->name }}</p>
                            <p class="truncate text-xs text-muted-foreground">{{ $user->role?->name ?? 'No role' }}</p>
                        </div>
                        <a href="{{ route('account') }}" wire:navigate @class(['is-active' => request()->routeIs('account', 'account.confirm')]) @if (request()->routeIs('account', 'account.confirm')) aria-current="page" @endif><x-ui.icon name="shield" /> Your account</a>
                        <button type="button" x-data x-on:click="window.mailroute.theme.set(!window.mailroute.theme.isDark())">
                            <x-ui.icon name="moon" class="dark:hidden" /><x-ui.icon name="sun" class="hidden dark:block" />
                            <span class="dark:hidden">Dark mode</span><span class="hidden dark:inline">Light mode</span>
                        </button>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"><x-ui.icon name="logout" /> Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- Phones and tablets: brand bar on top, dock at the bottom, everything else in a drawer --}}
        <div class="flex items-center gap-3 lg:hidden">
            <button type="button" x-on:click="nav = true" :aria-expanded="nav" class="ui-icon-btn max-md:hidden" aria-label="Menu"><x-ui.icon name="menu" /></button>
            <a href="{{ route('home') }}" wire:navigate class="flex min-h-11 items-center gap-2 text-base"><x-ui.logo class="size-7" /> mailroute</a>
            <x-ui.theme-toggle class="ml-auto" />
        </div>

        <main id="content" tabindex="-1" class="ui-enter block min-w-0 pb-10 max-lg:pb-24">
            @if ($current && $current['pages']->count() > 1)
                <x-ui.segmented tag="nav" ground class="mb-6" aria-label="{{ $current['label'] }}">
                    @foreach ($current['pages'] as $page)
                        <a href="{{ $page['url'] }}" wire:navigate @class(['is-active' => $page['active']]) @if ($page['active']) aria-current="page" @endif>{{ $page['label'] }}</a>
                    @endforeach
                </x-ui.segmented>
            @endif

            {{ $slot }}
        </main>
    </div>

    <nav class="ui-dock" aria-label="Shortcuts" style="grid-template-columns: repeat({{ $dock->count() + 1 }}, minmax(0, 1fr))">
        @foreach ($dock as $section)
            <a href="{{ $section['pages'][0]['url'] }}" wire:navigate @class(['is-active' => $section['active']]) @if ($section['active']) aria-current="true" @endif>
                <x-ui.icon :name="$section['icon']" /> {{ $section['label'] }}
                @if ($section['label'] === 'Inbox' && $user->can('view_inbox'))<livewire:inbox.unread key="unread-dock" />@endif
            </a>
        @endforeach
        <button type="button" x-on:click="nav = true" :aria-expanded="nav" @class(['is-active' => $current && ! $dock->contains('label', $current['label'])])><x-ui.icon name="menu" /> Menu</button>
    </nav>

    <div x-show="nav" x-cloak class="fixed inset-0 z-[1080] lg:hidden" x-trap.inert.noscroll="nav">
        <div x-show="nav" x-transition.opacity.duration.200ms class="ui-backdrop" x-on:click="nav = false"></div>
        <aside x-show="nav" x-transition:enter="duration-[240ms]" x-transition:enter-start="-translate-x-full motion-reduce:translate-x-0 motion-reduce:opacity-0" x-transition:leave="duration-200" x-transition:leave-end="-translate-x-full motion-reduce:translate-x-0 motion-reduce:opacity-0"
               class="ui-drawer left-0 w-[280px] max-w-[85vw] overflow-y-auto p-3" role="dialog" aria-modal="true" aria-label="Menu">
            <div class="flex items-center justify-between">
                <span class="flex items-center gap-2 px-2 text-base"><x-ui.logo class="size-7" /> mailroute</span>
                <button type="button" x-on:click="nav = false" class="ui-icon-btn" aria-label="Close menu"><x-ui.icon name="x" /></button>
            </div>
            <nav class="mt-2 flex flex-1 flex-col gap-0.5" aria-label="All pages">
                @foreach ($sections as $section)
                    @if ($section['pages']->count() > 1)<p class="px-2.5 pb-1 pt-3 text-xs text-muted-foreground">{{ $section['label'] }}</p>@endif
                    @foreach ($section['pages'] as $page)
                        <a href="{{ $page['url'] }}" wire:navigate @class(['ui-nav-link', 'is-active' => $page['active']]) @if ($page['active']) aria-current="page" @endif><x-ui.icon :name="$page['icon']" /> {{ $page['label'] }}</a>
                    @endforeach
                @endforeach
            </nav>
            <div class="mt-4 flex items-center gap-2.5 px-2">
                <a href="{{ route('account') }}" wire:navigate class="flex min-h-11 min-w-0 flex-1 items-center gap-2.5" @if (request()->routeIs('account', 'account.confirm')) aria-current="page" @endif>
                    <span class="ui-avatar" aria-hidden="true">{{ $user->initials() }}</span>
                    <span class="min-w-0"><span class="block truncate">{{ $user->name }}</span><span class="block truncate text-xs text-muted-foreground">Your account</span></span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="ui-icon-btn" aria-label="Sign out"><x-ui.icon name="logout" /></button>
                </form>
            </div>
        </aside>
    </div>

    <x-ui.loading />
    <x-ui.toast />
    @livewireScripts
</body>
</html>
