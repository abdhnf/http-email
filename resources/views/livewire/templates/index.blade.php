<div>
    <x-ui.page-header title="Templates"
        description="Subject and body with placeholders that get filled in per contact when a broadcast is sent.">
        <x-slot:actions>
            @can('manage_templates')
                <x-ui.button :href="route('templates.create')"><x-ui.icon name="plus" /> New template</x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center">
        <div class="relative sm:w-80">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
            <input wire:model.live.debounce.400ms="search" type="search" class="ui-field pl-9" placeholder="Search name, subject or variable" aria-label="Search templates">
        </div>
        <span class="text-sm text-muted-foreground sm:ml-auto">{{ number_format($templates->total()) }} of {{ number_format($total) }} {{ Str::plural('template', $total) }}</span>
    </div>

    @if ($templates->isEmpty())
        @php $filtered = $total > 0 && $search !== ''; @endphp
        <x-ui.card>
            <x-ui.empty :title="$filtered ? 'No templates match' : 'No templates yet'"
                :description="$filtered ? 'Change the search to see more.' : 'A template holds the subject and body once, so a broadcast only has to pick a list and a template.'">
                @if (! $filtered && auth()->user()->can('manage_templates'))
                    <x-ui.button :href="route('templates.create')"><x-ui.icon name="plus" /> Create a template</x-ui.button>
                @endif
            </x-ui.empty>
        </x-ui.card>
    @else
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach ($templates as $t)
                <x-ui.card :padding="false" wire:key="tpl-{{ $t->id }}" class="flex flex-col">
                    <div class="min-w-0 flex-1 px-5 py-4">
                        <div class="flex items-start justify-between gap-3">
                            <a href="{{ route('templates.edit', $t) }}" wire:navigate class="min-w-0">
                                <p class="truncate text-base">{{ $t->name }}</p>
                                <p class="mt-0.5 truncate text-sm text-muted-foreground">{{ $t->subject ?: '(no subject)' }}</p>
                            </a>
                            <span class="shrink-0 text-xs text-muted-foreground" data-tip="{{ \App\Support\Clock::show($t->updated_at) }}">{{ $t->updated_at->diffForHumans(short: true) }}</span>
                        </div>

                        @if (! empty($t->variables))
                            <div class="mt-3 flex flex-wrap gap-1">
                                @foreach (array_slice($t->variables, 0, 5) as $v)
                                    <span class="rounded-sm bg-muted px-1.5 py-0.5 font-mono text-xs">{{ $v }}</span>
                                @endforeach
                                @if (count($t->variables) > 5)
                                    <span class="text-xs text-muted-foreground">+{{ count($t->variables) - 5 }}</span>
                                @endif
                            </div>
                        @else
                            <p class="mt-3 text-xs text-muted-foreground">No variables. Every recipient gets the same text.</p>
                        @endif

                        @unless ($t->usesUnsubscribeLink())
                            <p class="mt-2 flex items-center gap-1.5 text-xs text-warn">
                                <x-ui.icon name="alert" class="size-3.5" /> No unsubscribe link in the body
                            </p>
                        @endunless
                    </div>

                    <div class="flex items-center gap-1.5 border-t border-border px-5 py-2.5">
                        <x-ui.button variant="secondary" size="sm" :href="route('templates.edit', $t)">Edit</x-ui.button>
                        @can('manage_templates')
                            <x-ui.button variant="ghost" size="sm" wire:click="duplicate({{ $t->id }})">Duplicate</x-ui.button>
                            <button type="button" wire:click="delete({{ $t->id }})" wire:confirm="Delete template {{ $t->name }}?"
                                    class="ui-icon-btn ml-auto hover:text-bad!" aria-label="Delete {{ $t->name }}">
                                <x-ui.icon name="trash" />
                            </button>
                        @endcan
                    </div>
                </x-ui.card>
            @endforeach
        </div>

        <div class="mt-4">{{ $templates->links() }}</div>
    @endif
</div>
