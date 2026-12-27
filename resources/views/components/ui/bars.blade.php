@props(['rows', 'unit', 'noun' => 'emails', 'label'])

{{-- One series over time. rows: list of label, month, date and n. One tab stop; the arrow keys move between bars. --}}
@php
    $count = count($rows);
    $step = max(1, (int) ceil(max(1, max(array_column($rows, 'n'))) / 4));
    $magnitude = 10 ** max(0, strlen((string) $step) - 1);
    $step = (int) (ceil($step / $magnitude) * $magnitude);
    $top = $step * 4;
@endphp

<div {{ $attributes->class('flex gap-3') }}>
    <div class="relative h-40 w-9 shrink-0 text-right text-xs tabular-nums text-muted-foreground" aria-hidden="true">
        @for ($v = 4; $v >= 0; $v--)
            <span class="absolute right-0 -translate-y-1/2 leading-none" style="top: {{ (4 - $v) * 25 }}%">{{ number_format($step * $v) }}</span>
        @endfor
    </div>
    <div class="relative min-w-0 flex-1">
        <div class="pointer-events-none absolute inset-x-0 top-0 flex h-40 flex-col justify-between">
            @for ($v = 0; $v < 5; $v++)<div class="border-t border-dashed border-border"></div>@endfor
        </div>
        <div class="relative flex items-end gap-[3px] sm:gap-1.5" role="group" aria-label="{{ $label }}"
             x-data="{
                 at: null,
                 cur: {{ $count - 1 }},
                 go(i) { this.$root.querySelectorAll('button')[Math.max(0, Math.min({{ $count - 1 }}, i))].focus(); },
             }"
             x-on:keydown.right.prevent="go(cur + 1)" x-on:keydown.left.prevent="go(cur - 1)"
             x-on:keydown.home.prevent="go(0)" x-on:keydown.end.prevent="go({{ $count - 1 }})"
             x-on:keydown.escape="at = null" x-on:click.outside="at = null">
            @foreach ($rows as $i => $row)
                @php $edge = $i < 2 ? 'left-0' : ($i > $count - 3 ? 'right-0' : 'left-1/2 -translate-x-1/2'); @endphp
                <button type="button" class="relative flex min-w-0 flex-1 flex-col items-center rounded-md"
                        :tabindex="cur === {{ $i }} ? 0 : -1" :aria-expanded="at === {{ $i }}"
                        x-on:focus="cur = at = {{ $i }}" x-on:blur="at = null" x-on:click="at = {{ $i }}"
                        x-on:pointerenter="$event.pointerType === 'mouse' && (at = {{ $i }})" x-on:pointerleave="$event.pointerType === 'mouse' && (at = null)"
                        aria-label="{{ $row['date'] }}: {{ number_format($row['n']) }} {{ $noun }}">
                    <span class="relative flex h-40 w-full max-w-12 flex-col justify-end">
                        <span class="rounded-t-sm transition-opacity" :class="at === {{ $i }} && 'opacity-80'"
                              style="background: {{ $row['n'] > 0 ? 'var(--chart-1)' : 'var(--muted)' }}; height: {{ $row['n'] > 0 ? 'max(3px, '.($row['n'] / $top * 100).'%)' : '4px' }}"></span>
                        <span x-show="at === {{ $i }}" x-cloak class="pointer-events-none absolute bottom-full z-10 mb-2 whitespace-nowrap rounded-lg bg-popover px-3 py-2 text-left text-xs text-foreground shadow-menu {{ $edge }}">
                            <span class="block">{{ $row['date'] }}</span>
                            <span class="block text-muted-foreground">{{ number_format($row['n']) }} {{ $noun }}</span>
                        </span>
                    </span>
                    <span @class(['mt-2 h-7 text-center text-xs leading-4 text-muted-foreground', 'hidden sm:block' => $count > 14 && $i % 3 !== 0])>
                        {{ $row['label'] }}
                        @if ($row['month'])<span class="block leading-none">{{ $row['month'] }}</span>@endif
                    </span>
                </button>
            @endforeach
        </div>
    </div>
</div>

<details class="mt-3 text-sm" wire:ignore.self>
    <summary class="inline-flex min-h-8 items-center link-underline pointer-coarse:min-h-11">Show as table</summary>
    <div class="mt-2 max-h-72 overflow-auto" tabindex="0" role="region" aria-label="{{ $label }} as a table">
        <table class="ui-table">
            <thead><tr><th>{{ ucfirst($unit) }}</th><th class="text-right">{{ ucfirst($noun) }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr><td class="whitespace-nowrap">{{ $row['date'] }}</td><td class="text-right tabular-nums">{{ number_format($row['n']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
