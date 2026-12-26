<div @if ($stage === 'running') wire:poll.2s="refresh" @endif>
    <x-ui.page-header title="Import contacts"
        description="Upload a spreadsheet, map its columns once, and the importer will create or update contacts in the background.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('contacts')"><x-ui.icon name="chevron-left" class="size-4" /> Back to contacts</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($uploadMax !== -1 && $uploadMax < 12 * 1024 * 1024)
        <div class="mb-4 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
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
                        <label for="im-file" class="form-label">Spreadsheet</label>
                        <input id="im-file" type="file" wire:model="file" @invalid('file') accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                               class="rz-dropzone block w-full px-4 py-6 text-sm text-muted file:mr-3 file:cursor-pointer file:rounded-control file:border-0 file:bg-accent file:px-3 file:py-2 file:text-sm file:font-semibold file:text-accent-fg">
                        <p class="mt-2 text-[12.5px] text-muted">
                            An <span class="font-mono">.xlsx</span> or <span class="font-mono">.csv</span> file, up to 10 MB and 50,000 rows.
                            Save old <span class="font-mono">.xls</span> files as .xlsx first.
                        </p>
                        <x-ui.error for="file" />
                        <div wire:loading wire:target="file" class="mt-2 text-[12.5px] text-muted">Uploading…</div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-line pt-4">
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="prepare">
                            <x-ui.icon name="upload" class="size-4" /> Continue to column mapping
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <div class="space-y-4">
                <x-ui.card>
                    <p class="text-[14px] font-semibold">Start from the template</p>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-muted">
                        It has the headers, sample rows and a guide sheet. Column colours separate the
                        standard columns from your custom variables.
                    </p>
                    <div class="mt-4 flex flex-col gap-2">
                        <x-ui.button variant="secondary" :href="route('contacts.template')" x-on:click.prevent="window.location = $el.href">
                            <x-ui.icon name="download" class="size-4" /> Download .xlsx template
                        </x-ui.button>
                        <a href="{{ route('contacts.template.csv') }}" class="text-center pointer-coarse:py-3 text-[12.5px] text-muted underline-offset-2 hover:text-ink hover:underline">
                            or download the CSV
                        </a>
                    </div>
                </x-ui.card>

                <x-ui.card>
                    <p class="text-[14px] font-semibold">Before you import</p>
                    <ul class="mt-2 space-y-2 text-[13px] leading-relaxed text-muted">
                        <li>The <span class="font-mono text-ink">email</span> column is required. Every other column name becomes a variable <span class="font-mono">&#123;&#123; column_name &#125;&#125;</span>.</li>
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
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-[14px] font-semibold">{{ $import->original_filename }}</p>
                            <p class="text-[12.5px] text-muted">
                                {{ strtoupper($import->format) }} · {{ count($headers) }} {{ Str::plural('column', count($headers)) }} found
                                · email column {{ $mapping['email'] !== null ? 'detected' : 'not detected' }}
                            </p>
                        </div>
                        @if (count($sheets) > 1)
                            <div class="flex items-center gap-2">
                                <label for="im-sheet" class="text-[12.5px] text-muted">Sheet</label>
                                <select id="im-sheet" wire:model.live="sheet" class="form-select h-8 pointer-coarse:h-11 w-40 py-0 text-[13px]">
                                    <option value="">Automatic</option>
                                    @foreach ($sheets as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="table min-w-[640px] text-[13px]">
                            <thead>
                                <tr>
                                    @foreach ($headers as $index => $header)
                                        <th @class([
                                            'border-b border-line px-3 py-2 text-left font-medium',
                                            'bg-accent-soft/70 text-accent' => $index === $mapping['email'] || $index === $mapping['name'],
                                            'text-muted' => $index !== $mapping['email'] && $index !== $mapping['name'],
                                        ])>
                                            <span class="block truncate">{{ $header !== '' ? $header : 'column '.($index + 1) }}</span>
                                            @if ($index === $mapping['email'])
                                                <span class="text-[11px] font-normal">email</span>
                                            @elseif ($index === $mapping['name'])
                                                <span class="text-[11px] font-normal">name</span>
                                            @endif
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview as $row)
                                    <tr class="border-b border-line last:border-b-0">
                                        @foreach ($headers as $index => $header)
                                            <td class="max-w-56 truncate text-muted">{{ $row[$index] ?? '' }}</td>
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
                    <p class="text-[14px] font-semibold">Column mapping</p>
                    <p class="mt-1 text-[12.5px] text-muted">Only the email column is required. We guessed the rest, and you can change it.</p>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="im-email-col" class="form-label">Email column</label>
                            <select id="im-email-col" wire:model="mapping.email" @invalid('mapping.email') class="form-select" required>
                                <option value="">Choose a column</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : 'column '.($index + 1) }}</option>
                                @endforeach
                            </select>
                            <x-ui.error for="mapping.email" />
                        </div>
                        <div>
                            <label for="im-name-col" class="form-label">Name column <span class="font-normal text-muted">(optional)</span></label>
                            <select id="im-name-col" wire:model="mapping.name" class="form-select">
                                <option value="">None</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : 'column '.($index + 1) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if ($mapping['custom'] !== [])
                        <div class="mt-4 border-t border-line pt-4">
                            <p class="eyebrow mb-2">Custom variables</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($mapping['custom'] as $key => $index)
                                    <span class="rounded-full border border-line bg-surface-2 px-2 py-0.5 font-mono text-[11.5px] text-muted">{{ $key }}</span>
                                @endforeach
                            </div>
                            <p class="mt-2 text-[12px] text-muted">Use them in a template as <span class="font-mono">&#123;&#123; key &#125;&#125;</span> or <span class="font-mono">&#123;&#123; custom.key &#125;&#125;</span>.</p>
                        </div>
                    @endif
                </x-ui.card>
            </div>

            <div class="space-y-4">
                <x-ui.card>
                    <p class="text-[14px] font-semibold">Add to a list</p>
                    <div class="mt-3 space-y-2 text-[13px]">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="new" class="form-check-input">
                            <span>New list</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="existing" class="form-check-input">
                            <span>Existing list</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="none" class="form-check-input">
                            <span>No list</span>
                        </label>
                    </div>

                    <div class="mt-3">
                        @if ($listChoice === 'new')
                            <input wire:model="listName" @invalid('listName') class="form-control" placeholder="List name, e.g. Newsletter November" aria-label="Name of the new list">
                            <p class="mt-1.5 text-[12px] text-muted">Leave empty to name it after today's date.</p>
                            <x-ui.error for="listName" />
                        @elseif ($listChoice === 'existing')
                            <select wire:model="listId" @invalid('listId') class="form-select" aria-label="Choose a list">
                                <option value="">Choose a list</option>
                                @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                            </select>
                            <x-ui.error for="listId" />
                        @else
                            <p class="text-[12.5px] text-muted">Contacts are saved without a list. You can add them to one later.</p>
                        @endif
                    </div>

                    <label class="mt-4 flex cursor-pointer items-start gap-2 border-t border-line pt-4 text-[13px]">
                        <input type="checkbox" wire:model="updateExisting" class="mt-0.5 form-check-input">
                        <span>
                            Update contacts that already exist
                            <span class="block text-[12px] text-muted">If this is off, existing addresses are skipped and counted as skipped.</span>
                        </span>
                    </label>
                </x-ui.card>

                <x-ui.card>
                    <div class="flex flex-col gap-2">
                        <x-ui.button wire:click="start" wire:loading.attr="disabled" wire:target="start">
                            <x-ui.icon name="upload" class="size-4" /> Start import
                        </x-ui.button>
                        <x-ui.button variant="ghost" wire:click="resetImport">Cancel and change file</x-ui.button>
                    </div>
                    <p class="mt-3 text-[12px] leading-relaxed text-muted">The import runs in the background. This page shows its progress and result.</p>
                </x-ui.card>
            </div>
        </div>
    @endif

    @if ($stage === 'running' && $import)
        <x-ui.card>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-[15px] font-semibold">Importing {{ $import->original_filename }}</p>
                    <p class="mt-0.5 text-[13px] text-muted">
                        {{ number_format($import->processed()) }} of {{ number_format($import->total_rows) }} rows processed
                        @if ($import->list) · to list {{ $import->list->name }} @endif
                    </p>
                </div>
                <span class="inline-flex items-center gap-2 text-[13px] text-muted">
                    <span class="size-2 rounded motion-safe:animate-pulse-full bg-accent"></span> running
                </span>
            </div>

            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-surface-2">
                <div class="h-full rounded-full bg-accent transition-[width] duration-500" style="width: {{ max(3, $import->progressPercent()) }}%"></div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped', 'failed_rows' => 'Failed'] as $field => $label)
                    <div>
                        <p class="text-[12px] text-muted">{{ $label }}</p>
                        <p class="text-[19px] font-semibold tabular-nums">{{ number_format($import->{$field}) }}</p>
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
                            <p class="text-[16px] font-semibold">{{ $failed ? 'Import failed' : 'Import finished' }}</p>
                            <x-ui.status :status="$failed ? 'failed' : 'completed'" />
                        </div>
                        <p class="mt-1 text-[13px] text-muted">
                            {{ $import->original_filename }}
                            @if ($import->list) · list <a href="{{ route('contacts', ['list' => $import->list->id]) }}" wire:navigate class="text-accent hover:underline">{{ $import->list->name }}</a>@endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($errors !== [])
                            <x-ui.button variant="secondary" :href="route('contacts.import.errors', $import)" x-on:click.prevent="window.location = $el.href">
                                <x-ui.icon name="download" class="size-4" /> Error report
                            </x-ui.button>
                        @endif
                        <x-ui.button variant="secondary" wire:click="resetImport"><x-ui.icon name="upload" class="size-4" /> Import another file</x-ui.button>
                        <x-ui.button :href="route('contacts')"><x-ui.icon name="users" class="size-4" /> View contacts</x-ui.button>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-4 border-t border-line pt-4 sm:grid-cols-4">
                    @foreach (['created' => 'Created', 'updated' => 'Updated', 'skipped' => 'Skipped', 'failed_rows' => 'Failed'] as $field => $label)
                        <div>
                            <p class="text-[12px] text-muted">{{ $label }}</p>
                            <p @class(['text-[24px] font-semibold tabular-nums', 'text-bad' => $field === 'failed_rows' && $import->{$field} > 0])>{{ number_format($import->{$field}) }}</p>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>

            @if ($errors !== [])
                <x-ui.card :padding="false">
                    <div class="border-b border-line px-5 py-3">
                        <p class="text-[14px] font-semibold">Rows that were not imported ({{ count($errors) }}{{ $import->failed_rows > count($errors) ? ' of '.number_format($import->failed_rows) : '' }})</p>
                        <p class="text-[12.5px] text-muted">Fix these rows in the file and import it again. The other contacts are saved.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table min-w-[560px] text-[13px]">
                            <thead>
                                <tr>
                                    <th>Row</th>
                                    <th>Value</th>
                                    <th>Reason</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (array_slice($errors, 0, 10) as $error)
                                    <tr class="">
                                        <td class="tabular-nums text-muted">{{ $error['row'] ?? '' }}</td>
                                        <td class="max-w-64 truncate font-mono text-[12px]">{{ $error['value'] ?? '' }}</td>
                                        <td class="text-muted">{{ $error['reason'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($errors) > 10)
                        <div class="border-t border-line px-5 py-3 text-[12.5px] text-muted">Showing the first 10 rows. Download the error report for the full list.</div>
                    @endif
                </x-ui.card>
            @endif
        </div>
    @endif
</div>
