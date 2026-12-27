<div @if ($stage === 'running') wire:poll.2s="refresh" @endif>
    <x-ui.page-header title="Import contacts"
        description="Upload a spreadsheet, map its columns once, and the importer will create or update contacts in the background.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('contacts')"><x-ui.icon name="chevron-left" /> Back to contacts</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($uploadMax !== -1 && $uploadMax < 12 * 1024 * 1024)
        <div class="mb-4 ui-alert bg-warn-soft text-warn">
            PHP on this server limits uploads to <strong>{{ round($uploadMax / 1024 / 1024, 1) }} MB</strong>
            (post_max_size {{ $postMax === -1 ? 'unlimited' : round($postMax / 1024 / 1024, 1).' MB' }}).
            Larger files are rejected before the importer sees them. Raise <code>upload_max_filesize</code> and
            <code>post_max_size</code> to at least 12M in php.ini, then restart PHP-FPM.
        </div>
    @endif

    @if ($stage === 'upload')
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_340px]">
            <x-ui.card>
                <form wire:submit="prepare" class="space-y-5">
                    <div>
                        <label for="im-file" class="ui-label">Spreadsheet</label>
                        <input id="im-file" type="file" wire:model="file" @invalid('file') accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                               class="ui-dropzone block w-full px-4 py-6 text-sm text-muted-foreground file:mr-3 file:cursor-pointer file:rounded-md file:border-0 file:bg-primary file:px-3 file:py-2 file:text-sm file:text-primary-foreground">
                        <p class="mt-2 text-sm text-muted-foreground">
                            An <span class="font-mono">.xlsx</span> or <span class="font-mono">.csv</span> file, up to 10 MB and 50,000 rows.
                            Save old <span class="font-mono">.xls</span> files as .xlsx first.
                        </p>
                        <x-ui.error for="file" />
                        <div wire:loading wire:target="file" class="mt-2 text-sm text-muted-foreground">Uploading…</div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-border pt-4">
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="prepare">
                            <x-ui.icon name="upload" /> Continue to column mapping
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <div class="space-y-4">
                <x-ui.card>
                    <p class="text-sm">Start from the template</p>
                    <p class="mt-1.5 text-sm text-muted-foreground">
                        It has the headers, sample rows and a guide sheet. Column colours separate the
                        standard columns from your custom variables.
                    </p>
                    <div class="mt-4 flex flex-col gap-2">
                        <x-ui.button variant="secondary" :href="route('contacts.template')" x-on:click.prevent="window.location = $el.href">
                            <x-ui.icon name="download" /> Download .xlsx template
                        </x-ui.button>
                        <a href="{{ route('contacts.template.csv') }}" class="text-center pointer-coarse:py-3 text-sm text-muted-foreground link-underline">
                            or download the CSV
                        </a>
                    </div>
                </x-ui.card>

                <x-ui.card>
                    <p class="text-sm">Before you import</p>
                    <ul class="mt-2 space-y-2 text-sm text-muted-foreground">
                        <li>The <span class="font-mono text-foreground">email</span> column is required. Every other column name becomes a variable <span class="font-mono">&#123;&#123; column_name &#125;&#125;</span>.</li>
                        <li>Addresses you already have are skipped, or updated if you tick the update option.</li>
                        <li>An import never resubscribes someone who unsubscribed.</li>
                        <li>Sample rows with an <span class="font-mono">@contoh.test</span> address are skipped.</li>
                    </ul>
                </x-ui.card>
            </div>
        </div>
    @endif

    @if ($stage === 'mapping' && $import)
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-[1fr_360px]">
            <div class="space-y-4">
                <x-ui.card :padding="false">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm">{{ $import->original_filename }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ strtoupper($import->format) }} · {{ count($headers) }} {{ Str::plural('column', count($headers)) }} found
                                · email column {{ $mapping['email'] !== null ? 'detected' : 'not detected' }}
                            </p>
                        </div>
                        @if (count($sheets) > 1)
                            <div class="flex items-center gap-2">
                                <label for="im-sheet" class="text-sm text-muted-foreground">Sheet</label>
                                <select id="im-sheet" wire:model.live="sheet" class="ui-field h-8 pointer-coarse:h-11 w-40 py-0 text-sm">
                                    <option value="">Automatic</option>
                                    @foreach ($sheets as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="ui-table min-w-[640px]">
                            <thead>
                                <tr>
                                    @foreach ($headers as $index => $header)
                                        <th @class([
                                            'bg-accent text-foreground' => $index === $mapping['email'] || $index === $mapping['name'],
                                            'text-muted-foreground' => $index !== $mapping['email'] && $index !== $mapping['name'],
                                        ])>
                                            <span class="block truncate">{{ $header !== '' ? $header : 'column '.($index + 1) }}</span>
                                            @if ($index === $mapping['email'])
                                                <span class="text-xs">email</span>
                                            @elseif ($index === $mapping['name'])
                                                <span class="text-xs">name</span>
                                            @endif
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview as $row)
                                    <tr>
                                        @foreach ($headers as $index => $header)
                                            <td class="max-w-56 truncate text-muted-foreground">{{ $row[$index] ?? '' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($preview === [])
                        <x-ui.empty title="No data rows" description="The file only has a header row, so there is nothing to import." />
                    @endif
                </x-ui.card>

                <x-ui.card>
                    <p class="text-sm">Column mapping</p>
                    <p class="mt-1 text-sm text-muted-foreground">Only the email column is required. We guessed the rest, and you can change it.</p>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="im-email-col" class="ui-label">Email column</label>
                            <select id="im-email-col" wire:model="mapping.email" @invalid('mapping.email') class="ui-field" required>
                                <option value="">Choose a column</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : 'column '.($index + 1) }}</option>
                                @endforeach
                            </select>
                            <x-ui.error for="mapping.email" />
                        </div>
                        <div>
                            <label for="im-name-col" class="ui-label">Name column <span class="text-muted-foreground">(optional)</span></label>
                            <select id="im-name-col" wire:model="mapping.name" class="ui-field">
                                <option value="">None</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : 'column '.($index + 1) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if ($mapping['custom'] !== [])
                        <div class="mt-4 border-t border-border pt-4">
                            <p class="mb-2 text-xs text-muted-foreground">Custom variables</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($mapping['custom'] as $key => $index)
                                    <span class="rounded-sm bg-muted px-1.5 py-0.5 font-mono text-xs">{{ $key }}</span>
                                @endforeach
                            </div>
                            <p class="mt-2 text-xs text-muted-foreground">Use them in a template as <span class="font-mono">&#123;&#123; key &#125;&#125;</span> or <span class="font-mono">&#123;&#123; custom.key &#125;&#125;</span>.</p>
                        </div>
                    @endif
                </x-ui.card>
            </div>

            <div class="space-y-4">
                <x-ui.card>
                    <p class="text-sm">Add to a list</p>
                    <div class="mt-3 space-y-2 text-sm">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="new" class="ui-check">
                            <span>New list</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="existing" class="ui-check">
                            <span>Existing list</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="none" class="ui-check">
                            <span>No list</span>
                        </label>
                    </div>

                    <div class="mt-3">
                        @if ($listChoice === 'new')
                            <input wire:model="listName" @invalid('listName') class="ui-field" placeholder="List name, e.g. Newsletter November" aria-label="Name of the new list">
                            <p class="mt-1.5 text-xs text-muted-foreground">Leave empty to name it after today's date.</p>
                            <x-ui.error for="listName" />
                        @elseif ($listChoice === 'existing')
                            <select wire:model="listId" @invalid('listId') class="ui-field" aria-label="Choose a list">
                                <option value="">Choose a list</option>
                                @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                            </select>
                            <x-ui.error for="listId" />
                        @else
                            <p class="text-sm text-muted-foreground">Contacts are saved without a list. You can add them to one later.</p>
                        @endif
                    </div>

                    <label class="mt-4 flex cursor-pointer items-start gap-2 border-t border-border pt-4 text-sm">
                        <input type="checkbox" wire:model="updateExisting" class="mt-0.5 ui-check">
                        <span>
                            Update contacts that already exist
                            <span class="block text-xs text-muted-foreground">If this is off, existing addresses are skipped and counted as skipped.</span>
                        </span>
                    </label>
                </x-ui.card>

                <x-ui.card>
                    <div class="flex flex-col gap-2">
                        <x-ui.button wire:click="start" wire:loading.attr="disabled" wire:target="start">
                            <x-ui.icon name="upload" /> Start import
                        </x-ui.button>
                        <x-ui.button variant="ghost" wire:click="resetImport">Cancel and change file</x-ui.button>
                    </div>
                    <p class="mt-3 text-xs text-muted-foreground">The import runs in the background. This page shows its progress and result.</p>
                </x-ui.card>
            </div>
        </div>
    @endif

    @if ($stage === 'running' && $import)
        <x-ui.card>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-base">Importing {{ $import->original_filename }}</p>
                    <p class="mt-0.5 text-sm text-muted-foreground">
                        {{ number_format($import->processed()) }} of {{ number_format($import->total_rows) }} rows processed
                        @if ($import->list) · to list {{ $import->list->name }} @endif
                    </p>
                </div>
                <span class="inline-flex items-center gap-2 text-sm text-muted-foreground">
                    <span class="ui-dot size-2 text-info"></span> running
                </span>
            </div>

            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-muted">
                <div class="h-full rounded-full bg-primary transition-[width] duration-500" style="width: {{ max(3, $import->progressPercent()) }}%"></div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped', 'failed_rows' => 'Failed'] as $field => $label)
                    <div>
                        <p class="text-xs text-muted-foreground">{{ $label }}</p>
                        <p class="text-lg tabular-nums">{{ number_format($import->{$field}) }}</p>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
    @endif

    @if ($stage === 'done' && $import)
        @php
            $failed = $import->status === 'failed';
            $errors = $import->errors ?? [];
        @endphp

        <div class="space-y-4">
            <x-ui.card>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <p class="text-base">{{ $failed ? 'Import failed' : 'Import finished' }}</p>
                            <x-ui.status :status="$failed ? 'failed' : 'completed'" />
                        </div>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ $import->original_filename }}
                            @if ($import->list) · list <a href="{{ route('contacts', ['list' => $import->list->id]) }}" wire:navigate class="link-underline">{{ $import->list->name }}</a>@endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($errors !== [])
                            <x-ui.button variant="secondary" :href="route('contacts.import.errors', $import)" x-on:click.prevent="window.location = $el.href">
                                <x-ui.icon name="download" /> Error report
                            </x-ui.button>
                        @endif
                        <x-ui.button variant="secondary" wire:click="resetImport"><x-ui.icon name="upload" /> Import another file</x-ui.button>
                        <x-ui.button :href="route('contacts')"><x-ui.icon name="users" /> View contacts</x-ui.button>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-4 border-t border-border pt-4 sm:grid-cols-4">
                    @foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped', 'failed_rows' => 'Failed'] as $field => $label)
                        <div>
                            <p class="text-xs text-muted-foreground">{{ $label }}</p>
                            <p @class(['text-2xl tabular-nums', 'text-bad' => $field === 'failed_rows' && $import->{$field} > 0])>{{ number_format($import->{$field}) }}</p>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

            @if ($errors !== [])
                <x-ui.card :padding="false">
                    <div class="border-b border-border px-5 py-3">
                        <p class="text-sm">Rows that were not imported ({{ count($errors) }}{{ $import->failed_rows > count($errors) ? ' of '.number_format($import->failed_rows) : '' }})</p>
                        <p class="text-sm text-muted-foreground">Fix these rows in the file and import it again. The other contacts are saved.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="ui-table min-w-[560px]">
                            <thead>
                                <tr>
                                    <th>Row</th>
                                    <th>Value</th>
                                    <th>Reason</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (array_slice($errors, 0, 10) as $error)
                                    <tr>
                                        <td class="tabular-nums text-muted-foreground">{{ $error['row'] ?? '' }}</td>
                                        <td class="max-w-64 truncate font-mono text-xs">{{ $error['value'] ?? '' }}</td>
                                        <td class="text-muted-foreground">{{ $error['reason'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($errors) > 10)
                        <div class="border-t border-border px-5 py-3 text-sm text-muted-foreground">Showing the first 10 rows. Download the error report for the full list.</div>
                    @endif
                </x-ui.card>
            @endif
        </div>
    @endif
</div>
