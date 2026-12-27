@props(['endpoint', 'base'])

{{-- One row of the API reference: the summary is always visible, fields and examples open below it. --}}
@php
    $requests = ['Request' => \App\Http\ApiReference::curl($base, $endpoint)];
    foreach ($endpoint['variants'] ?? [] as $title => $example) {
        $requests[$title] = \App\Http\ApiReference::curl($base, ['example' => $example] + $endpoint);
    }
    $sections = array_filter(['Query' => $endpoint['query'] ?? [], 'Headers' => $endpoint['headers'] ?? [], 'Body' => $endpoint['body'] ?? []]);
@endphp

<details class="ui-endpoint group border-t border-border">
    <summary class="flex min-h-11 cursor-pointer items-center gap-3 px-6 py-3">
        <span class="flex min-w-0 flex-1 flex-col gap-1 sm:flex-row sm:items-baseline sm:gap-4">
            <code class="flex min-w-0 items-baseline gap-2 font-mono text-sm sm:w-72 sm:shrink-0">
                <span class="w-14 shrink-0 text-xs text-muted-foreground">{{ $endpoint['method'] }}</span><span class="min-w-0 break-words">{{ $endpoint['path'] }}</span>
            </code>
            <span class="text-sm text-muted-foreground">{{ $endpoint['summary'] }}</span>
        </span>
        <x-ui.icon name="chevron-down" class="text-muted-foreground transition-transform duration-200 group-open:rotate-180" />
    </summary>

    <div class="space-y-5 px-6 pb-6 pt-1">
        <p class="text-sm text-muted-foreground">
            @isset($endpoint['note']){{ $endpoint['note'] }} @endisset
            Key: <span class="text-foreground">{{ \App\Http\ApiReference::access($endpoint['key']) }}</span>@if ($endpoint['key'] === 'read') or full access @endif
        </p>

        @foreach ($sections as $title => $fields)
            <div>
                <h3 class="text-sm">{{ $title }}</h3>
                <dl class="mt-2 divide-y divide-border border-y border-border">
                    @foreach ($fields as [$name, $type, $description])
                        <div class="flex flex-col gap-1 py-2.5 sm:flex-row sm:gap-4">
                            <dt class="sm:w-56 sm:shrink-0">
                                <code class="font-mono text-sm">{{ $name }}</code>
                                <span class="ml-1.5 text-xs text-muted-foreground">{{ $type }}@if ($fields[$loop->index][3] ?? false), required @endif</span>
                            </dt>
                            <dd class="text-sm text-muted-foreground">{{ $description }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach

        @foreach ($requests as $title => $curl)
            <div data-request>
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm">{{ $title }}</h3>
                    <x-ui.copy js="$root.closest('[data-request]').querySelector('pre').innerText" />
                </div>
                <pre tabindex="0" class="mt-2 overflow-x-auto rounded-md bg-muted p-3 font-mono text-xs leading-5">{{ $curl }}</pre>
            </div>
        @endforeach

        <div>
            <h3 class="text-sm">Response</h3>
            <pre tabindex="0" class="mt-2 overflow-x-auto rounded-md bg-muted p-3 font-mono text-xs leading-5">{{ \App\Http\ApiReference::json($endpoint['response']) }}</pre>
        </div>
    </div>
</details>
