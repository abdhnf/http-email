<div>
    <x-ui.page-header title="One line to change"
        description="The API follows Resend's request and response format. Point an existing Resend integration at this server, or call it with any HTTP client.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('docs.openapi')" download><x-ui.icon name="download" /> OpenAPI file</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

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

            {{-- The chosen group is kept in the address, so a link such as /dashboard/docs#contacts opens it. --}}
            <x-ui.card :padding="false" x-data="{
                groups: {{ Js::from(array_keys($groups)) }},
                group: '{{ array_key_first($groups) }}',
                read() { const name = location.hash.slice(1); if (this.groups.includes(name)) this.group = name },
                show(name) { this.group = name; history.replaceState(history.state, '', '#' + name) },
            }" x-init="read()" x-on:hashchange.window="read()">
                <h2 class="sr-only">Endpoints</h2>
                <div class="border-b border-border px-4 py-2.5">
                    <x-ui.segmented small role="tablist" aria-label="Endpoint group">
                        @foreach ($groups as $name => $group)
                            <button type="button" role="tab" id="tab-{{ $name }}" aria-controls="group-{{ $name }}" x-on:click="show('{{ $name }}')"
                                    aria-selected="{{ $loop->first ? 'true' : 'false' }}" :aria-selected="group === '{{ $name }}'">{{ $group['title'] }}</button>
                        @endforeach
                    </x-ui.segmented>
                </div>

                @foreach ($groups as $name => $group)
                    <div role="tabpanel" id="group-{{ $name }}" aria-labelledby="tab-{{ $name }}" x-show="group === '{{ $name }}'" @unless ($loop->first) x-cloak @endunless>
                        <p class="max-w-2xl px-6 py-4 text-sm text-muted-foreground">{{ $group['description'] }}</p>
                        @foreach ($group['endpoints'] as $endpoint)
                            <x-docs.endpoint :$endpoint :$base />
                        @endforeach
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
                <h2 class="text-base">Key permissions</h2>
                <dl class="mt-3 space-y-3">
                    @foreach (\App\Models\ApiKey::PERMISSIONS as $value => $label)
                        <div>
                            <dt class="text-sm">{{ $label }}</dt>
                            <dd class="text-sm text-muted-foreground">{{ \App\Models\ApiKey::DESCRIPTIONS[$value] }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mt-3 text-sm text-muted-foreground">A key sees only the emails it sent. <span class="text-foreground">Read all emails</span> is a separate choice when you create the key. A new key does not see what the key it replaces has sent.</p>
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
                <h2 class="text-base">Lists</h2>
                <p class="mt-1 text-sm text-muted-foreground">Newest first, 20 at a time. While <span class="font-mono">has_more</span> is true, ask again with <span class="font-mono">after</span> set to the last id.</p>
                <pre tabindex="0" class="mt-3 overflow-x-auto rounded-md bg-muted p-3 font-mono text-xs">GET /contacts?limit=100&amp;after=42</pre>
                <p class="mt-3 text-sm text-muted-foreground">Each key can make {{ number_format((int) config('mailroute.api_rate_limit')) }} requests per minute.</p>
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
