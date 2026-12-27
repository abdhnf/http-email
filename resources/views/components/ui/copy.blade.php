@props(['js'])

{{-- $js is the JavaScript expression for the text to copy. The icon turns into a tick for a second. --}}
<button type="button" x-data="{ copied: false }"
        x-on:click="navigator.clipboard.writeText({{ $js }}); copied = true; setTimeout(() => copied = false, 1000)"
        {{ $attributes->class('ui-btn ui-btn--ghost ui-btn--sm') }}>
    <span class="grid *:col-start-1 *:row-start-1 *:transition-[opacity,scale] *:duration-200" aria-hidden="true">
        <x-ui.icon name="copy" x-bind:class="copied && 'opacity-0 motion-safe:scale-50'" />
        <x-ui.icon name="check" class="opacity-0 motion-safe:scale-50" x-bind:class="copied && 'opacity-100! scale-100!'" />
    </span>
    Copy<span class="sr-only" role="status" x-text="copied ? 'Copied' : ''"></span>
</button>
