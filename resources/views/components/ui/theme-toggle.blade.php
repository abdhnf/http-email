<button type="button"
        x-data="{ dark: window.mailroute.theme.isDark() }"
        x-on:theme-changed.window="dark = $event.detail.dark"
        x-on:click="window.mailroute.theme.set(!dark)"
        {{ $attributes->class('ui-icon-btn') }}
        :aria-label="dark ? 'Switch to light mode' : 'Switch to dark mode'">
    <x-ui.icon name="moon" x-show="!dark" />
    <x-ui.icon name="sun" x-show="dark" x-cloak />
</button>
