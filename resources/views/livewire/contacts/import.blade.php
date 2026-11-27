<div @if ($stage === 'running') wire:poll.2s="refresh" @endif>
    <x-ui.page-header eyebrow="Audience" title="Import contacts"
        description="Upload a spreadsheet, map its columns once, and the importer will create or update contacts in the background.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('contacts')"><x-ui.icon name="chevron-left" class="size-4" /> Back to contacts</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($uploadMax !== -1 && $uploadMax < 12 * 1024 * 1024)
        <div class="mb-4 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
            PHP di server ini membatasi unggahan ke <strong>{{ round($uploadMax / 1024 / 1024, 1) }} MB</strong>
            (post_max_size {{ $postMax === -1 ? 'tanpa batas' : round($postMax / 1024 / 1024, 1).' MB' }}).
            Impor besar akan gagal sebelum diperiksa. Naikkan <code>upload_max_filesize</code> dan
            <code>post_max_size</code> ke minimal 12M di php.ini, lalu restart PHP-FPM.
        </div>
    @endif

    @if ($stage === 'upload')
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[1fr_340px]">
            <x-ui.card>
                <form wire:submit="prepare" class="space-y-5">
                    <div>
                        <label for="im-file" class="label">Spreadsheet</label>
                        <input id="im-file" type="file" wire:model="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                               class="block w-full cursor-pointer rounded-[4px] border border-dashed border-line bg-surface px-3 py-6 text-sm text-muted file:mr-3 file:rounded-[4px] file:border-0 file:bg-accent file:px-3 file:py-2 file:text-sm file:font-medium file:text-white hover:border-accent">
                        <p class="mt-2 text-[12.5px] text-muted">
                            File <span class="font-mono">.xlsx</span> atau <span class="font-mono">.csv</span>, maksimal 10 MB dan 50.000 baris.
                            File <span class="font-mono">.xls</span> lama harus disimpan ulang sebagai .xlsx.
                        </p>
                        @error('file') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        <div wire:loading wire:target="file" class="mt-2 text-[12.5px] text-muted">Mengunggah…</div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 border-t border-line pt-4">
                        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="prepare">
                            <x-ui.icon name="upload" class="size-4" /> Lanjut ke pemetaan kolom
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <div class="space-y-4">
                <x-ui.card>
                    <p class="text-[14px] font-semibold">Mulai dari template</p>
                    <p class="mt-1.5 text-[13px] leading-relaxed text-muted">
                        Template sudah berisi header, contoh baris, dan sheet panduan. Warna kolom menandai
                        kolom dasar dan kolom variabel kustom.
                    </p>
                    <div class="mt-4 flex flex-col gap-2">
                        <x-ui.button variant="secondary" :href="route('contacts.template')" x-on:click.prevent="window.location = $el.href">
                            <x-ui.icon name="download" class="size-4" /> Unduh template .xlsx
                        </x-ui.button>
                        <a href="{{ route('contacts.template.csv') }}" class="text-center text-[12.5px] text-muted underline-offset-2 hover:text-ink hover:underline">
                            atau unduh CSV
                        </a>
                    </div>
                </x-ui.card>

                <x-ui.card>
                    <p class="text-[14px] font-semibold">Yang perlu diketahui</p>
                    <ul class="mt-2 space-y-2 text-[13px] leading-relaxed text-muted">
                        <li>Kolom <span class="font-mono text-ink">email</span> wajib; nama kolom lain otomatis menjadi variabel <span class="font-mono">&#123;&#123; nama_kolom &#125;&#125;</span>.</li>
                        <li>Alamat yang sudah ada dilewati, atau diperbarui kalau opsi perbarui dicentang.</li>
                        <li>Kontak yang berhenti berlangganan tidak akan ikut berlangganan lagi karena impor.</li>
                        <li>Baris contoh beralamat <span class="font-mono">@contoh.test</span> dilewati otomatis.</li>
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
                                {{ strtoupper($import->format) }} · {{ count($headers) }} kolom terdeteksi
                                · header di baris {{ $mapping['email'] !== null ? 'terbaca' : 'belum' }}
                            </p>
                        </div>
                        @if (count($sheets) > 1)
                            <div class="flex items-center gap-2">
                                <label for="im-sheet" class="text-[12.5px] text-muted">Sheet</label>
                                <select id="im-sheet" wire:model.live="sheet" class="field h-8 w-40 py-0 text-[13px]">
                                    <option value="">Otomatis</option>
                                    @foreach ($sheets as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-[13px]">
                            <thead>
                                <tr>
                                    @foreach ($headers as $index => $header)
                                        <th @class([
                                            'border-b border-line px-3 py-2 text-left font-medium',
                                            'bg-accent-soft/70 text-accent' => $index === $mapping['email'] || $index === $mapping['name'],
                                            'text-muted' => $index !== $mapping['email'] && $index !== $mapping['name'],
                                        ])>
                                            <span class="block truncate">{{ $header !== '' ? $header : 'kolom '.($index + 1) }}</span>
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
                                            <td class="max-w-56 truncate px-3 py-2 text-muted">{{ $row[$index] ?? '' }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($preview === [])
                        <x-ui.empty title="Tidak ada baris data" description="File hanya berisi header. Tidak ada yang bisa diimpor." />
                    @endif
                </x-ui.card>

                <x-ui.card>
                    <p class="text-[14px] font-semibold">Pemetaan kolom</p>
                    <p class="mt-1 text-[12.5px] text-muted">Hanya kolom email yang wajib. Kolom lain sudah ditebak otomatis dan bisa diubah.</p>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="im-email-col" class="label">Kolom email</label>
                            <select id="im-email-col" wire:model="mapping.email" class="field" required>
                                <option value="">— pilih kolom —</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : 'kolom '.($index + 1) }}</option>
                                @endforeach
                            </select>
                            @error('mapping.email') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="im-name-col" class="label">Kolom nama <span class="font-normal text-muted">(opsional)</span></label>
                            <select id="im-name-col" wire:model="mapping.name" class="field">
                                <option value="">— tidak ada —</option>
                                @foreach ($headers as $index => $header)
                                    <option value="{{ $index }}">{{ $header !== '' ? $header : 'kolom '.($index + 1) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if ($mapping['custom'] !== [])
                        <div class="mt-4 border-t border-line pt-4">
                            <p class="eyebrow mb-2">Variabel kustom</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($mapping['custom'] as $key => $index)
                                    <span class="rounded-full border border-line bg-surface-2 px-2 py-0.5 font-mono text-[11.5px] text-muted">{{ $key }}</span>
                                @endforeach
                            </div>
                            <p class="mt-2 text-[12px] text-muted">Dipanggil di template sebagai <span class="font-mono">&#123;&#123; key &#125;&#125;</span> atau <span class="font-mono">&#123;&#123; custom.key &#125;&#125;</span>.</p>
                        </div>
                    @endif
                </x-ui.card>
            </div>

            <div class="space-y-4">
                <x-ui.card>
                    <p class="text-[14px] font-semibold">Masukkan ke list</p>
                    <div class="mt-3 space-y-2 text-[13px]">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="new" class="size-4 accent-[var(--c-accent)]">
                            <span>List baru</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="existing" class="size-4 accent-[var(--c-accent)]">
                            <span>List yang sudah ada</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="listChoice" value="none" class="size-4 accent-[var(--c-accent)]">
                            <span>Tanpa list</span>
                        </label>
                    </div>

                    <div class="mt-3">
                        @if ($listChoice === 'new')
                            <input wire:model="listName" class="field" placeholder="Nama list, mis. Newsletter November" aria-label="Nama list baru">
                            <p class="mt-1.5 text-[12px] text-muted">Kosongkan untuk memakai nama otomatis dengan tanggal hari ini.</p>
                            @error('listName') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        @elseif ($listChoice === 'existing')
                            <select wire:model="listId" class="field" aria-label="Pilih list">
                                <option value="">— pilih list —</option>
                                @foreach ($lists as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach
                            </select>
                            @error('listId') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        @else
                            <p class="text-[12.5px] text-muted">Kontak disimpan tanpa list. Bisa dimasukkan ke list lain nanti.</p>
                        @endif
                    </div>

                    <label class="mt-4 flex cursor-pointer items-start gap-2 border-t border-line pt-4 text-[13px]">
                        <input type="checkbox" wire:model="updateExisting" class="mt-0.5 size-4 accent-[var(--c-accent)]">
                        <span>
                            Perbarui data kontak yang sudah ada
                            <span class="block text-[12px] text-muted">Kalau tidak dicentang, alamat yang sudah ada dilewati dan dihitung "skipped".</span>
                        </span>
                    </label>
                </x-ui.card>

                <x-ui.card>
                    <div class="flex flex-col gap-2">
                        <x-ui.button wire:click="start" wire:loading.attr="disabled" wire:target="start">
                            <x-ui.icon name="upload" class="size-4" /> Mulai impor
                        </x-ui.button>
                        <x-ui.button variant="ghost" wire:click="resetImport">Batal dan ganti file</x-ui.button>
                    </div>
                    <p class="mt-3 text-[12px] leading-relaxed text-muted">Impor berjalan di background. Halaman ini menampilkan progres dan ringkasan.</p>
                </x-ui.card>
            </div>
        </div>
    @endif

    @if ($stage === 'running' && $import)
        <x-ui.card>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-[15px] font-semibold">Mengimpor {{ $import->original_filename }}</p>
                    <p class="mt-0.5 text-[13px] text-muted">
                        {{ number_format($import->processed()) }} dari {{ number_format($import->total_rows) }} baris diproses
                        @if ($import->list) · ke list {{ $import->list->name }} @endif
                    </p>
                </div>
                <span class="inline-flex items-center gap-2 text-[13px] text-muted">
                    <span class="size-2 animate-pulse rounded-full bg-accent"></span> berjalan
                </span>
            </div>

            <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-surface-2">
                <div class="h-full rounded-full bg-accent transition-[width] duration-500" style="width: {{ max(3, $import->progressPercent()) }}%"></div>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                @foreach (['created' => 'Dibuat', 'updated' => 'Diperbarui', 'skipped' => 'Dilewati', 'failed_rows' => 'Gagal'] as $field => $label)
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
                            <p class="text-[16px] font-semibold">{{ $failed ? 'Impor gagal' : 'Impor selesai' }}</p>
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
                                <x-ui.icon name="download" class="size-4" /> Laporan error
                            </x-ui.button>
                        @endif
                        <x-ui.button variant="secondary" wire:click="resetImport"><x-ui.icon name="upload" class="size-4" /> Impor file lain</x-ui.button>
                        <x-ui.button :href="route('contacts')"><x-ui.icon name="users" class="size-4" /> Lihat kontak</x-ui.button>
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-2 gap-4 border-t border-line pt-4 sm:grid-cols-4">
                    @foreach (['created' => 'Dibuat', 'updated' => 'Diperbarui', 'skipped' => 'Dilewati', 'failed_rows' => 'Gagal'] as $field => $label)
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
                        <p class="text-[14px] font-semibold">Baris yang tidak masuk ({{ count($errors) }}{{ $import->failed_rows > count($errors) ? ' dari '.number_format($import->failed_rows) : '' }})</p>
                        <p class="text-[12.5px] text-muted">Perbaiki baris ini di file lalu impor ulang; kontak lain sudah tersimpan.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-[13px]">
                            <thead>
                                <tr class="text-left text-[12px] text-muted">
                                    <th class="px-5 py-2 font-medium">Baris</th>
                                    <th class="px-3 py-2 font-medium">Nilai</th>
                                    <th class="px-5 py-2 font-medium">Alasan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach (array_slice($errors, 0, 10) as $error)
                                    <tr class="border-t border-line">
                                        <td class="px-5 py-2 tabular-nums text-muted">{{ $error['row'] ?? '—' }}</td>
                                        <td class="max-w-64 truncate px-3 py-2 font-mono text-[12px]">{{ $error['value'] ?? '' }}</td>
                                        <td class="px-5 py-2 text-muted">{{ $error['reason'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if (count($errors) > 10)
                        <div class="border-t border-line px-5 py-3 text-[12.5px] text-muted">10 baris pertama ditampilkan. Unduh laporan untuk daftar lengkapnya.</div>
                    @endif
                </x-ui.card>
            @endif
        </div>
    @endif
</div>
