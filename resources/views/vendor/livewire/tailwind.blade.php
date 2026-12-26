@php
    $scrollTo ??= 'body';
    $scroll = $scrollTo !== false ? "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()" : '';
    $page = $paginator->getPageName();
@endphp

<div>
    @if ($paginator->hasPages())
        <nav aria-label="Pages" class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-[13px] tabular-nums text-muted">{{ number_format($paginator->firstItem()) }} to {{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}</p>
            <ul class="pagination flex-wrap">
                <li @class(['page-item', 'disabled' => $paginator->onFirstPage()])>
                    <button type="button" class="page-link" wire:click="previousPage('{{ $page }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled($paginator->onFirstPage()) aria-label="Previous page"><x-ui.icon name="chevron-left" class="size-4" /></button>
                </li>
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li class="page-item disabled max-sm:hidden"><span class="page-link">{{ $element }}</span></li>
                    @else
                        @foreach ($element as $number => $url)
                            <li wire:key="page-{{ $page }}-{{ $number }}" @class(['page-item', 'active' => $number === $paginator->currentPage(), 'max-sm:hidden' => $number !== $paginator->currentPage()])>
                                <button type="button" class="page-link" wire:click="gotoPage({{ $number }}, '{{ $page }}')" x-on:click="{{ $scroll }}" aria-label="Page {{ $number }}" @if ($number === $paginator->currentPage()) aria-current="page" @endif>{{ $number }}</button>
                            </li>
                        @endforeach
                    @endif
                @endforeach
                <li @class(['page-item', 'disabled' => ! $paginator->hasMorePages()])>
                    <button type="button" class="page-link" wire:click="nextPage('{{ $page }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages()) aria-label="Next page"><x-ui.icon name="chevron-right" class="size-4" /></button>
                </li>
            </ul>
        </nav>
    @endif
</div>
