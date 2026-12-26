@props(['email' => null, 'html' => null, 'text' => null, 'height' => 'h-[520px]', 'fill' => false, 'srcdoc' => null])

@php
    // Bisa dipanggil dengan model Email atau dengan isi mentah (preview template).
    $bodyHtml = $html ?? $email?->html;
    $bodyText = $text ?? $email?->text;
    // $srcdoc: what the preview shows instead of the source, for mail from strangers (App\Inbound\SafeHtml).
    // With $fill the panel grows into a stretched card; on phones it keeps a fixed height.
    $panelHeight = $fill ? 'h-[360px] lg:h-full' : $height;
@endphp

{{-- Tabbed view of an email body. The HTML preview runs in a sandboxed iframe without scripts. --}}
<div x-data="{ tab: '{{ $bodyHtml ? 'html' : 'text' }}', copied: false }"
     @class(['lg:flex lg:h-full lg:min-h-0 lg:flex-col' => $fill]) {{ $attributes }}>
    <div class="flex items-center justify-between gap-2 border-b border-line px-3 pt-2">
        <div class="flex gap-1 overflow-x-auto [scrollbar-width:none]" role="tablist">
            @foreach (['html' => 'Preview', 'text' => 'Plain text', 'source' => 'HTML source'] as $key => $label)
                <button type="button" role="tab" x-on:click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'"
                        class="-mb-px pointer-coarse:min-h-11 whitespace-nowrap border-b-2 px-3 py-2 text-[13px] transition-colors"
                        :class="tab === '{{ $key }}' ? 'border-accent font-medium text-ink' : 'border-transparent text-muted hover:text-ink'">{{ $label }}</button>
            @endforeach
        </div>
        <button type="button" class="mb-1.5 pointer-coarse:min-h-11 inline-flex items-center gap-1.5 rounded-control px-2 py-1 text-[12.5px] text-muted hover:bg-surface-2 hover:text-ink"
                x-show="tab !== 'html'" x-cloak
                x-on:click="navigator.clipboard.writeText(tab === 'text' ? @js($bodyText ?? '') : @js($bodyHtml ?? '')); copied = true; setTimeout(() => copied = false, 1500)">
            <x-ui.icon name="copy" class="size-3.5" /><span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
        </button>
    </div>
    <div x-show="tab === 'html'" @class(['bg-white', 'lg:flex lg:min-h-0 lg:flex-1' => $fill])>
        @if ($bodyHtml)
            <iframe srcdoc="{{ $srcdoc ?? $bodyHtml }}" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" class="{{ $panelHeight }} w-full" title="Email preview"></iframe>
        @else
            <p class="p-6 text-sm text-slate-500">This email has no HTML body.</p>
        @endif
    </div>
    <pre x-show="tab === 'text'" x-cloak class="{{ $panelHeight }} overflow-auto whitespace-pre-wrap p-5 font-mono text-[12.5px] leading-relaxed">{{ $bodyText ?? 'This email has no plain-text body.' }}</pre>
    <pre x-show="tab === 'source'" x-cloak class="{{ $panelHeight }} overflow-auto whitespace-pre-wrap p-5 font-mono text-[12px] leading-relaxed">{{ $bodyHtml ?? 'This email has no HTML body.' }}</pre>
</div>