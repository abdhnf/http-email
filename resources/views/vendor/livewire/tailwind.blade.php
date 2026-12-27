@php
    $scrollTo ??= 'body';
    $scroll = $scrollTo !== false ? "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()" : '';
    $page = $paginator->getPageName();
@endphp

<div>
    @if ($paginator->hasPages())
        <nav aria-label="Pages" class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm tabular-nums text-muted-foreground">{{ number_format($paginator->firstItem()) }} to {{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}</p>
            <ul class="flex flex-wrap items-center gap-0.5">
                <li>
                    <button type="button" class="ui-page" wire:click="previousPage('{{ $page }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled($paginator->onFirstPage()) aria-label="Previous page"><x-ui.icon name="chevron-left" /></button>
                </li>
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="max-sm:hidden"><span class="ui-page">{{ $element }}</span></li>
                    @else
                        @foreach ($element as $number => $url)
                            <li wire:key="page-{{ $page }}-{{ $number }}" @class(['max-sm:hidden' => $number !== $paginator->currentPage()])>
                                <button type="button" class="ui-page" wire:click="gotoPage({{ $number }}, '{{ $page }}')" x-on:click="{{ $scroll }}" aria-label="Page {{ $number }}" @if ($number === $paginator->currentPage()) aria-current="page" @endif>{{ $number }}</button>
                            </li>
                        @endforeach
                    @endif
                @endforeach
                <li>
                    <button type="button" class="ui-page" wire:click="nextPage('{{ $page }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages()) aria-label="Next page"><x-ui.icon name="chevron-right" /></button>
                </li>
            </ul>
        </nav>
    @endif
</div>
