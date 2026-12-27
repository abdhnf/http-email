@props(['email' => null, 'html' => null, 'text' => null, 'height' => 'h-[520px]', 'fill' => false, 'srcdoc' => null])

@php
    // Called with an Email, or with raw bodies for a template preview.
    $bodyHtml = $html ?? $email?->html;
    $bodyText = $text ?? $email?->text;
    // $srcdoc: what the preview shows instead of the source, for mail from strangers (App\Inbound\SafeHtml).
    // With $fill the panel grows into a stretched card; on phones it keeps a fixed height.
    $panelHeight = $fill ? 'h-[360px] xl:h-full' : $height;
@endphp

{{-- Tabbed view of an email body. The HTML preview runs in a sandboxed iframe without scripts. --}}
<div x-data="{ tab: '{{ $bodyHtml ? 'html' : 'text' }}' }"
     @class(['xl:flex xl:h-full xl:min-h-0 xl:flex-col' => $fill]) {{ $attributes }}>
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-2.5">
        <x-ui.segmented small role="tablist" aria-label="Email body">
            @foreach (['html' => 'Preview', 'text' => 'Plain text', 'source' => 'HTML source'] as $key => $label)
                <button type="button" role="tab" x-on:click="tab = '{{ $key }}'" aria-selected="{{ $key === ($bodyHtml ? 'html' : 'text') ? 'true' : 'false' }}" :aria-selected="tab === '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </x-ui.segmented>
        <x-ui.copy x-show="tab !== 'html'" x-cloak js="tab === 'text' ? {{ Js::from($bodyText ?? '') }} : {{ Js::from($bodyHtml ?? '') }}" />
    </div>
    <div x-show="tab === 'html'" @class(['bg-white', 'xl:flex xl:min-h-0 xl:flex-1' => $fill])>
        @if ($bodyHtml)
            <iframe srcdoc="{{ $srcdoc ?? $bodyHtml }}" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" class="{{ $panelHeight }} w-full" title="Email preview"></iframe>
        @else
            <p class="p-6 text-sm text-slate-500">This email has no HTML body.</p>
        @endif
    </div>
    <pre x-show="tab === 'text'" x-cloak class="{{ $panelHeight }} overflow-auto whitespace-pre-wrap p-5 font-mono text-xs leading-5">{{ $bodyText ?? 'This email has no plain-text body.' }}</pre>
    <pre x-show="tab === 'source'" x-cloak class="{{ $panelHeight }} overflow-auto whitespace-pre-wrap p-5 font-mono text-xs leading-5">{{ $bodyHtml ?? 'This email has no HTML body.' }}</pre>
</div>
