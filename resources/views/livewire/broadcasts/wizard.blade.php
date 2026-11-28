<div class="-mb-24 flex min-h-[calc(100dvh-5rem)] flex-col lg:min-h-[calc(100dvh-2.5rem)]">
    <x-ui.page-header eyebrow="Audience" title="New broadcast"
        description="Empat langkah: audiens, konten, pengiriman, lalu review. Isi di-snapshot saat mulai, jadi mengubah template nanti tidak mengubah kampanye yang sedang jalan.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('broadcasts')"><x-ui.icon name="chevron-left" class="size-4" /> Broadcasts</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Stepper --}}
    <ol class="mb-4 hidden flex-wrap items-center gap-x-2 gap-y-2 text-[12.5px] sm:flex">
        @foreach ([1 => 'Audiens', 2 => 'Konten', 3 => 'Pengiriman', 4 => 'Review'] as $number => $label)
            <li class="flex items-center gap-2">
                <span @class([
                    'grid size-6 place-items-center rounded-full text-[11.5px] font-semibold',
                    'bg-accent text-white' => $step === $number,
                    'bg-ok-soft text-ok' => $step > $number,
                    'bg-surface-2 text-muted' => $step < $number,
                ])>{{ $step > $number ? '✓' : $number }}</span>
                <span @class(['font-medium text-ink' => $step === $number, 'text-muted' => $step !== $number])>{{ $label }}</span>
            </li>
            @if (! $loop->last)<li class="text-subtle" aria-hidden="true">›</li>@endif
        @endforeach
    </ol>

    {{-- KPI: how many people this broadcast reaches --}}
    <x-ui.card class="mb-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <p class="eyebrow">Audiens</p>
                <p class="mt-1 text-[30px] font-semibold leading-none tabular-nums">{{ number_format($audience) }}</p>
                <p class="mt-1 truncate text-[13px] text-muted">
                    kontak berlangganan · {{ $form['list_id'] && $lists->firstWhere('id', $form['list_id']) ? $lists->firstWhere('id', $form['list_id'])->name : 'semua list' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @if ($form['list_id'] && $lists->firstWhere('id', $form['list_id']))
                    <x-ui.badge tone="accent">{{ $lists->firstWhere('id', $form['list_id'])->name }}</x-ui.badge>
                @else
                    <x-ui.badge>Semua list</x-ui.badge>
                @endif
                @if ($audience === 0)
                    <x-ui.badge tone="warn" dot>Belum ada penerima</x-ui.badge>
                @endif
            </div>
        </div>
    </x-ui.card>

    @if ($step === 1)
        <x-ui.card>
            <p class="text-[15px] font-semibold">1. Audiens</p>
            <p class="mt-1 text-[13px] text-muted">Hanya kontak berstatus subscribed yang masuk. Kontak yang berhenti berlangganan di tengah jalan otomatis dilewati.</p>

            <div class="mt-4 space-y-4">
                <div>
                    <label for="wz-name" class="label">Nama broadcast</label>
                    <input id="wz-name" wire:model="form.name" class="field" placeholder="Newsletter November" required>
                    @error('form.name') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="wz-list" class="label">List / grup</label>
                    <select id="wz-list" wire:model.live="form.list_id" class="field">
                        <option value="">Semua kontak berlangganan</option>
                        @foreach ($lists as $l)
                            <option value="{{ $l->id }}">{{ $l->name }} ({{ $l->contacts_count }})</option>
                        @endforeach
                    </select>
                    @error('form.list_id') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    <p class="mt-2 text-[12.5px] text-muted">
                        Audiens saat ini: <span class="font-medium text-ink">{{ number_format($audience) }}</span> penerima.
                    </p>
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($step === 2)
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-ui.card class="flex flex-col">
                <p class="text-[15px] font-semibold">2. Konten</p>
                <p class="mt-1 text-[13px] text-muted">Pilih template untuk mengisi semuanya sekaligus, atau tulis langsung di sini.</p>

                <div class="mt-4 space-y-4">
                    <div>
                        <label for="wz-tpl" class="label">Template <span class="font-normal text-muted">(opsional)</span></label>
                        <select id="wz-tpl" wire:model.live="form.template_id" class="field">
                            <option value="">Tanpa template (tulis langsung)</option>
                            @foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                        </select>
                        @error('form.template_id') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="wz-from" class="label">Pengirim (From)</label>
                            <input id="wz-from" wire:model="form.from" class="field" placeholder="Acme &#60;hello@acme.com&#62;" autocomplete="off" required>
                            @error('form.from') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                            @unless ($hasDefaultFrom)
                                <p class="mt-1.5 text-[12px] text-muted">Set sekali di Settings → Sending.</p>
                            @endunless
                        </div>
                        <div>
                            <label for="wz-reply" class="label">Reply-To <span class="font-normal text-muted">(opsional)</span></label>
                            <input id="wz-reply" wire:model="form.reply_to" class="field" placeholder="support@acme.com" autocomplete="off">
                            @error('form.reply_to') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="wz-subject" class="label">Subjek</label>
                        <input id="wz-subject" wire:model.live.debounce.500ms="form.subject" class="field" placeholder="Halo &#123;&#123; name &#125;&#125;, ada kabar baru" required>
                        @error('form.subject') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center gap-1">
                            <label for="wz-html" class="label mb-0 mr-1">Body HTML</label>
                            <div class="mb-1.5 flex flex-wrap items-center gap-1" role="toolbar" aria-label="Format teks HTML">
                                @foreach ([
                                    ['<strong>', '</strong>', 'B', 'Tebal'],
                                    ['<em>', '</em>', 'I', 'Miring'],
                                    ['<u>', '</u>', 'U', 'Garis bawah'],
                                    ['<a href="">', '</a>', 'Link', 'Tautan'],
                                    ['<h2>', '</h2>', 'H2', 'Judul bagian'],
                                    ["<ul>\\n  <li>", "</li>\\n</ul>", 'Daftar', 'Daftar berbutir'],
                                    ['<blockquote>', '</blockquote>', 'Kutip', 'Kutipan'],
                                ] as [$open, $close, $label, $hint])
                                    <button type="button" title="{{ $hint }}"
                                            x-on:click="window.mailrouteWrapSelection($refs.body, @js($open), @js($close))"
                                            class="grid h-8 min-w-8 place-items-center rounded-[4px] border border-line px-2 text-[12px] font-medium text-muted transition-colors hover:border-accent hover:text-accent">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <textarea id="wz-html" x-ref="body" wire:model.live.debounce.500ms="form.html" rows="14" spellcheck="false" class="field font-mono text-[12.5px] leading-relaxed"></textarea>
                        @error('form.html') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="wz-text" class="label">Versi teks <span class="font-normal text-muted">(opsional)</span></label>
                        <textarea id="wz-text" wire:model="form.text" rows="4" class="field text-[13px] leading-relaxed"></textarea>
                        @error('form.text') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>

                    <div class="rounded-xl border border-line bg-surface-2/50 p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="text-[12.5px] font-medium">Sisipkan variabel ke</p>
                            <div class="inline-flex rounded-lg border border-line bg-surface p-0.5 text-[11.5px]">
                                @foreach (['subject' => 'Subjek', 'html' => 'HTML', 'text' => 'Teks'] as $value => $label)
                                    <button type="button" wire:click="setTarget('{{ $value }}')" @class([
                                        'rounded-md px-2 py-0.5',
                                        'bg-accent text-white' => $target === $value,
                                        'text-muted hover:text-ink' => $target !== $value,
                                    ])>{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ([
                                'name' => 'Nama penerima',
                                'email' => 'Alamat email',
                                'broadcast_name' => 'Nama kampanye',
                                'unsubscribe_url' => 'Tautan berhenti langganan',
                            ] as $key => $hint)
                                <button type="button" wire:click="insert('{{ $key }}')" title="{{ $hint }}"
                                        class="rounded-full border border-line bg-surface px-2 py-0.5 font-mono text-[11.5px] text-muted transition-colors hover:border-accent hover:text-accent">{{ $key }}</button>
                            @endforeach
                            @foreach ($customKeys as $key)
                                <button type="button" wire:click="insert('{{ $key }}')"
                                        class="rounded-full border border-accent/40 bg-accent-soft px-2 py-0.5 font-mono text-[11.5px] text-accent transition-colors hover:border-accent">{{ $key }}</button>
                            @endforeach
                        </div>

                        @if ($customKeys === [])
                            <p class="mt-2 text-[11.5px] text-muted">
                                Belum ada kolom kustom. Tambahkan di halaman Contacts (dialog kontak, bagian Kolom kustom) atau lewat impor.
                            </p>
                        @endif
                        <p class="mt-2 text-[11.5px] text-muted">Nilai diambil dari data tiap kontak saat dikirim.</p>
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padding="false" class="flex flex-col">
                <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-3">
                    <div>
                        <p class="text-[14px] font-semibold">Preview</p>
                        <p class="text-[12px] text-muted">Data contoh: Raka Pratama, Lumen Nusantara.</p>
                    </div>
                    @if ($preview)
                        <x-ui.button variant="secondary" size="sm" wire:click="openPreview" class="shrink-0">
                            <x-ui.icon name="expand" class="size-3.5" /> Perbesar
                        </x-ui.button>
                    @endif
                </div>
                @if ($preview)
                    <div class="px-4 pt-3">
                        <p class="text-[12px] text-muted">Subjek</p>
                        <p class="truncate text-[13.5px] font-medium" title="{{ $preview->subject }}">{{ $preview->subject }}</p>
                    </div>
                    <div class="mt-2 flex min-h-0 flex-1 flex-col">
                        <x-email-body :html="$preview->html" :text="$preview->text" height="h-[380px]" fill class="lg:min-h-0 lg:flex-1" />
                    </div>
                @else
                    <x-ui.empty title="Belum ada isi" description="Preview muncul setelah subjek atau body diisi." />
                @endif
            </x-ui.card>
        </div>
    @endif

    @if ($step === 3)
        <x-ui.card>
            <p class="text-[15px] font-semibold">3. Pengiriman</p>
            <p class="mt-1 text-[13px] text-muted">Bawaan: kirim sekarang, selewat kuota provider. Batasi per menit kalau mau menaikkan volume secara perlahan.</p>

            <div class="mt-4 space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="wz-route" class="label">Rute <span class="font-normal text-muted">(opsional)</span></label>
                        <select id="wz-route" wire:model="form.route" class="field">
                            <option value="">Ikuti aturan routing</option>
                            @foreach ($routes as $r)<option value="{{ $r->name }}">{{ $r->name }}</option>@endforeach
                        </select>
                        @error('form.route') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="wz-rate" class="label">Maksimal per menit <span class="font-normal text-muted">(opsional)</span></label>
                        <input id="wz-rate" wire:model="form.per_minute" class="field" inputmode="numeric" placeholder="mis. 60">
                        @error('form.per_minute') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="border-t border-line pt-4">
                    <span class="label">Waktu kirim</span>
                    <div class="mt-1 flex flex-col gap-2 text-[13px] sm:flex-row sm:gap-6">
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="form.schedule_mode" value="now" class="size-4 accent-[var(--c-accent)]"> Kirim sekarang
                        </label>
                        <label class="flex cursor-pointer items-center gap-2">
                            <input type="radio" wire:model.live="form.schedule_mode" value="later" class="size-4 accent-[var(--c-accent)]"> Jadwalkan
                        </label>
                    </div>

                    @if ($form['schedule_mode'] === 'later')
                        <div class="mt-3 sm:w-64">
                            <label for="wz-when" class="sr-only">Tanggal dan jam</label>
                            <input id="wz-when" type="datetime-local" wire:model="form.scheduled_at" class="field">
                            @error('form.scheduled_at') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>
            </div>
        </x-ui.card>
    @endif

    @if ($step === 4)
        <x-ui.card>
            <p class="text-[15px] font-semibold">4. Review</p>
            <p class="mt-1 text-[13px] text-muted">Setelah dimulai, penerima dikunci. Tautan berhenti berlangganan ditambahkan otomatis kalau belum ada di body.</p>

            <dl class="mt-4 divide-y divide-line text-[13.5px]">
                @foreach ([
                    'Nama' => $form['name'],
                    'Audiens' => $form['list_id'] ? optional($lists->firstWhere('id', $form['list_id']))->name : 'Semua kontak berlangganan',
                    'Penerima' => number_format($audience).' kontak berlangganan',
                    'Pengirim' => $form['from'],
                    'Reply-To' => $form['reply_to'] ?: '—',
                    'Subjek' => $form['subject'],
                    'Template' => $form['template_id'] ? optional($templates->firstWhere('id', $form['template_id']))->name : 'Tanpa template',
                    'Rute' => $form['route'] ?: 'Ikuti aturan routing',
                    'Per menit' => $form['per_minute'] ?: 'Secepat kapasitas provider',
                    'Jadwal' => $form['schedule_mode'] === 'later' && $form['scheduled_at'] !== '' ? $form['scheduled_at'] : 'Kirim sekarang',
                ] as $label => $value)
                    <div class="flex flex-col gap-1 py-2 sm:flex-row sm:items-baseline sm:gap-4">
                        <dt class="shrink-0 text-muted sm:w-32">{{ $label }}</dt>
                        <dd class="min-w-0 break-words font-medium">{{ $value !== '' ? $value : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>
    @endif

    {{-- Sticky step actions --}}
    <div class="sticky bottom-0 z-20 mt-auto -mx-4 border-t border-line bg-canvas/95 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] shadow-[0_-10px_20px_-16px_rgba(15,23,42,0.35)] backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-10 lg:px-10">
        <div class="flex flex-wrap items-center gap-2">
            @if ($step > 1)
                <x-ui.button variant="secondary" wire:click="back"><x-ui.icon name="chevron-left" class="size-4" /> Kembali</x-ui.button>
            @endif
            @if ($step < 4)
                <x-ui.button wire:click="next" wire:loading.attr="disabled" wire:target="next" class="flex-1 sm:flex-none">Lanjut</x-ui.button>
            @else
                <x-ui.button wire:click="start" wire:loading.attr="disabled" wire:target="start" class="flex-1 sm:flex-none">
                    <x-ui.icon name="send" class="size-4" /> Mulai broadcast
                </x-ui.button>
            @endif
            <p class="text-[12.5px] text-muted sm:ml-auto">Langkah {{ $step }} dari 4</p>
        </div>
    </div>

    @if ($showPreview)
        <x-ui.modal title="Preview email" close="$set('showPreview', false)" wide>
            @if ($preview)
                <p class="text-[12px] text-muted">Subjek</p>
                <p class="text-[14px] font-medium">{{ $preview->subject }}</p>
                <div class="mt-3 overflow-hidden rounded-xl border border-line">
                    <x-email-body :html="$preview->html" :text="$preview->text" height="h-[55vh]" />
                </div>
            @else
                <p class="text-[13px] text-muted">Belum ada isi untuk dipreview.</p>
            @endif
        </x-ui.modal>
    @endif
</div>
