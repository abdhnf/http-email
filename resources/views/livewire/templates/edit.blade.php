<div>
    <x-ui.page-header :title="$template ? 'Edit template' : 'New template'"
        description="Tulis subjek dan body sekali. Variabel diisi per kontak saat broadcast dikirim.">
        <x-slot:actions>
            <x-ui.button variant="ghost" :href="route('templates')"><x-ui.icon name="chevron-left" class="size-4" /> Templates</x-ui.button>
            <x-ui.button type="submit" form="tpl-form" wire:loading.attr="disabled" wire:target="save">Save template</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($unknown !== [])
        <div class="mb-4 flex items-start gap-2 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0" />
            <div>
                <p class="font-medium">Variabel ini tidak dikenal</p>
                <p class="mt-0.5">
                    @foreach ($unknown as $u)<span class="mr-1 font-mono">{{ $u }}</span>@endforeach
                    — kemungkinan typo. Variabel yang tidak ada akan dikosongkan saat dikirim.
                </p>
            </div>
        </div>
    @endif

    @unless ($hasUnsubscribe)
        <div class="mb-4 flex items-start gap-2 rounded-xl border border-line bg-surface-2 px-4 py-3 text-[13px] text-muted">
            <x-ui.icon name="alert" class="mt-0.5 size-4 shrink-0 text-muted" />
            <p>Body belum memuat <span class="font-mono text-ink">unsubscribe_url</span>. Tautan berhenti berlangganan tetap ditambahkan otomatis di footer saat broadcast, tapi lebih baik ditulis sendiri supaya posisinya rapi.</p>
        </div>
    @endunless

    <form id="tpl-form" wire:submit="save" class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="space-y-4">
            <x-ui.card>
                <div class="space-y-4">
                    <div>
                        <label for="tpl-name" class="form-label">Nama template</label>
                        <input id="tpl-name" wire:model="name" class="form-control" placeholder="Newsletter November" required autocomplete="off">
                        @error('name') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <div class="flex items-center justify-between">
                            <label for="tpl-subject" class="form-label">Subjek</label>
                            <span class="mb-1.5 text-[12px] text-muted">klik chip variabel untuk menyisipkan</span>
                        </div>
                        <input id="tpl-subject" wire:model.live.debounce.500ms="subject" class="form-control"
                               x-on:focus="$wire.setTarget('subject')" placeholder="Halo &#123;&#123; name &#125;&#125;, ada kabar baru" autocomplete="off">
                        @error('subject') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card :padding="false">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3">
                    <div class="flex items-center gap-2">
                        <p class="text-[14px] font-semibold">Body</p>
                        <span class="text-[12px] text-muted">sisipkan ke:</span>
                        <div class="inline-flex rounded-control border border-line p-0.5 text-[12px]">
                            @foreach (['subject' => 'Subjek', 'html' => 'HTML', 'text' => 'Teks'] as $value => $label)
                                <button type="button" wire:click="setTarget('{{ $value }}')" @class([
                                    'rounded-md px-2 py-0.5',
                                    'bg-accent text-accent-fg' => $target === $value,
                                    'text-muted hover:text-ink' => $target !== $value,
                                ])>{{ $label }}</button>
                            @endforeach
                        </div>
                    </div>
                    <button type="button" wire:click="$toggle('showText')" class="text-[12.5px] text-accent hover:underline">
                        {{ $showText ? 'Sembunyikan versi teks' : 'Tambah versi teks' }}
                    </button>
                </div>

                <div class="space-y-4 p-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-1">
                            <label for="tpl-html" class="form-label mb-0 mr-1">HTML</label>
                            <div class="mb-1.5 flex flex-wrap items-center gap-1" role="toolbar" aria-label="Format teks HTML">
                                @foreach ([
                                    ['<strong>', '</strong>', 'B', 'Tebal'],
                                    ['<em>', '</em>', 'I', 'Miring'],
                                    ['<u>', '</u>', 'U', 'Garis bawah'],
                                    ['<a href="">', '</a>', 'Link', 'Tautan'],
                                    ['<h2>', '</h2>', 'H2', 'Judul bagian'],
                                    ["<ul>\n  <li>", "</li>\n</ul>", 'Daftar', 'Daftar berbutir'],
                                    ['<blockquote>', '</blockquote>', 'Kutip', 'Kutipan'],
                                ] as [$open, $close, $label, $hint])
                                    <button type="button" title="{{ $hint }}"
                                            x-on:click="window.mailrouteWrapSelection($refs.body, @js($open), @js($close))"
                                            class="grid h-8 min-w-8 pointer-coarse:h-11 pointer-coarse:min-w-11 place-items-center rounded-control border border-line px-2 text-[12px] font-medium text-muted transition-colors hover:border-accent hover:text-accent">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                        <textarea id="tpl-html" x-ref="body" wire:model.live.debounce.500ms="html" rows="16" spellcheck="false"
                                  x-on:focus="$wire.setTarget('html')"
                                  class="form-control font-mono text-[12.5px] leading-relaxed" placeholder="<h1>Halo &#123;&#123; name &#125;&#125;</h1>"></textarea>
                        <p class="mt-1.5 text-[12px] text-muted">Tombol format menyisipkan tag di sekitar teks yang dipilih. Tag tetap HTML biasa — tidak ada skrip yang dijalankan.</p>
                        @error('html') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>

                    @if ($showText)
                        <div>
                            <label for="tpl-text" class="form-label">Versi teks <span class="font-normal text-muted">(opsional, memperbaiki deliverability)</span></label>
                            <textarea id="tpl-text" wire:model.live.debounce.500ms="text" rows="6"
                                      x-on:focus="$wire.setTarget('text')"
                                      class="form-control text-[13.5px] leading-relaxed" placeholder="Halo &#123;&#123; name &#125;&#125;, ..."></textarea>
                            @error('text') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>
            </x-ui.card>
        </div>

        <div class="flex flex-col gap-4">
            <x-ui.card :padding="false">
                <div class="border-b border-line px-5 py-3">
                    <p class="text-[14px] font-semibold">Variabel</p>
                    <p class="text-[12px] text-muted">Masuk ke <span class="font-medium text-ink">{{ ['subject' => 'subjek', 'html' => 'body HTML', 'text' => 'versi teks'][$target] }}</span>.</p>
                </div>

                <div class="space-y-3 px-5 py-4">
                    <div>
                        <p class="eyebrow mb-1.5">Bawaan</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach (['name' => 'Nama penerima', 'email' => 'Alamat email', 'broadcast_name' => 'Nama kampanye', 'unsubscribe_url' => 'Tautan berhenti langganan'] as $key => $hint)
                                <button type="button" wire:click="insert('{{ $key }}')" title="{{ $hint }}"
                                        class="rounded-full border border-line px-2 py-0.5 font-mono text-[11.5px] text-muted transition-colors hover:border-accent hover:text-accent">
                                    {{ $key }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <p class="eyebrow mb-1.5">Dari kolom kontak</p>
                        @if ($customKeys === [])
                            <p class="text-[12.5px] text-muted">Belum ada kolom kustom. Impor kontak dengan kolom tambahan, lalu variabelnya muncul di sini.</p>
                        @else
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($customKeys as $key)
                                    <button type="button" wire:click="insert('{{ $key }}')"
                                            class="rounded-full border border-line px-2 py-0.5 font-mono text-[11.5px] text-muted transition-colors hover:border-accent hover:text-accent">
                                        {{ $key }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @if ($used !== [])
                        <div class="border-t border-line pt-3">
                            <p class="eyebrow mb-1.5">Dipakai di template ini</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($used as $key)
                                    <span class="rounded-full bg-accent-soft px-2 py-0.5 font-mono text-[11.5px] text-accent">{{ $key }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card :padding="false" class="flex flex-col lg:flex-1">
                <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-3">
                    <div>
                        <p class="text-[14px] font-semibold">Preview</p>
                        <p class="text-[12px] text-muted">Data contoh: Raka Pratama, Lumen Nusantara.</p>
                    </div>
                    <x-ui.button variant="secondary" size="sm" wire:click="openPreview" class="shrink-0">
                        <x-ui.icon name="expand" class="size-3.5" /> Perbesar
                    </x-ui.button>
                </div>
                <div class="px-4 pt-3">
                    <p class="text-[12px] text-muted">Subjek</p>
                    <p class="truncate text-[13.5px] font-medium" title="{{ $preview->subject }}">{{ $preview->subject }}</p>
                </div>
                <div class="mt-2 flex min-h-0 flex-1 flex-col">
                    <x-email-body :html="$preview->html" :text="$preview->text" height="h-[360px]" fill class="lg:min-h-0 lg:flex-1" />
                </div>
            </x-ui.card>
        </div>
    </form>

    @if ($showPreview)
        <x-ui.modal title="Preview email" close="$set('showPreview', false)" wide>
            <p class="text-[12px] text-muted">Subjek</p>
            <p class="text-[14px] font-medium">{{ $preview->subject }}</p>
            <div class="mt-3 overflow-hidden rounded-xl border border-line">
                <x-email-body :html="$preview->html" :text="$preview->text" height="h-[55vh]" />
            </div>
        </x-ui.modal>
    @endif
</div>
