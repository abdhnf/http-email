<div>
    <x-ui.page-header title="One line to change"
        description="The API follows Resend's request and response format. Point an existing Resend integration at this server, or call it with any HTTP client." />

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_320px]">
        <div class="min-w-0 space-y-4">
            <x-ui.card :padding="false" x-data="{ tab: 'curl' }">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-4 py-2.5">
                    <x-ui.segmented small role="tablist" aria-label="Language">
                        @foreach (['curl' => 'cURL', 'node' => 'Node.js', 'python' => 'Python', 'php' => 'PHP'] as $key => $label)
                            <button type="button" role="tab" x-on:click="tab = '{{ $key }}'" aria-selected="{{ $key === 'curl' ? 'true' : 'false' }}" :aria-selected="tab === '{{ $key }}'">{{ $label }}</button>
                        @endforeach
                    </x-ui.segmented>
                    <x-ui.copy js="$refs[tab].innerText" />
                </div>
                @foreach ($snippets as $key => $code)
                    <pre tabindex="0" x-ref="{{ $key }}" x-show="tab === '{{ $key }}'" @if ($key !== 'curl') x-cloak @endif
                         class="overflow-x-auto p-5 font-mono text-xs leading-5">{{ $code }}</pre>
                @endforeach
            </x-ui.card>

            <x-ui.card :padding="false">
                <h2 class="px-6 pb-2 pt-5 text-base">Endpoints</h2>
                @foreach ($endpoints as [$method, $path, $desc])
                    <div class="flex flex-col gap-1 border-t border-border px-6 py-3 sm:flex-row sm:items-baseline sm:gap-4">
                        <code class="flex shrink-0 items-baseline gap-2 font-mono text-sm sm:w-56">
                            <span class="w-12 text-xs text-muted-foreground">{{ $method }}</span>{{ $path }}
                        </code>
                        <p class="text-sm text-muted-foreground">{{ $desc }}</p>
                    </div>
                @endforeach
            </x-ui.card>

            <x-ui.card :padding="false">
                <h2 class="px-6 pb-2 pt-5 text-base">Request body</h2>
                @foreach ($fields as [$name, $type, $desc])
                    <div class="flex flex-col gap-1 border-t border-border px-6 py-3 sm:flex-row sm:gap-4">
                        <div class="shrink-0 sm:w-56">
                            <code class="font-mono text-sm">{{ $name }}</code>
                            <span class="ml-1.5 text-xs text-muted-foreground">{{ $type }}</span>
                        </div>
                        <p class="text-sm text-muted-foreground">{{ $desc }}</p>
                    </div>
                @endforeach
            </x-ui.card>
        </div>

        <div class="space-y-4">
            <x-ui.card>
                <h2 class="text-base">Base URL</h2>
                <p class="mt-3 break-all font-mono">{{ $base }}</p>
                <p class="mt-1 text-muted-foreground">Also served under <span class="font-mono">/v1</span>.</p>
                <x-ui.button variant="secondary" size="sm" :href="route('keys')" class="mt-4">Create an API key</x-ui.button>
            </x-ui.card>

            <x-ui.card>
                <h2 class="text-base">Headers</h2>
                <dl class="mt-3 space-y-3">
                    @foreach ($headers as [$name, $desc])
                        <div>
                            <dt class="font-mono text-sm">{{ $name }}</dt>
                            <dd class="text-sm text-muted-foreground">{{ $desc }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card>
                <h2 class="text-base">Errors</h2>
                <p class="mt-1 text-sm text-muted-foreground">Same shape as Resend.</p>
                <pre class="mt-3 overflow-x-auto rounded-md bg-muted p-3 font-mono text-xs">{
  "statusCode": 422,
  "name": "validation_error",
  "message": "…"
}</pre>
                <ul class="mt-3 space-y-1 text-sm text-muted-foreground">
                    <li><span class="font-mono text-foreground">401</span> missing_api_key, restricted_api_key</li>
                    <li><span class="font-mono text-foreground">403</span> invalid_api_key</li>
                    <li><span class="font-mono text-foreground">404</span> not_found</li>
                    <li><span class="font-mono text-foreground">422</span> validation_error</li>
                    <li><span class="font-mono text-foreground">429</span> rate_limit_exceeded</li>
                </ul>
            </x-ui.card>
        </div>
    </div>
</div>
