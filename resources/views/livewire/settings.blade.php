<div>
    <x-ui.page-header title="Router settings" />

    <form wire:submit="save" class="max-w-2xl space-y-4">
        <x-ui.card>
            <h2 class="text-[15px] font-semibold">Sending</h2>
            <div class="mt-4">
                <label for="s-from" class="form-label">Default from address</label>
                <input id="s-from" wire:model="default_from" class="form-control" placeholder="Acme <noreply@acme.com>">
                <p class="mt-1.5 text-[12.5px] text-muted">Used when an API request leaves out <code class="font-mono">from</code>, and prefilled for test emails.</p>
                @error('default_from') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-[15px] font-semibold">Failover</h2>
            <p class="mt-1 text-[13px] text-muted">After this many failures in a row, a provider is skipped for the cooldown period. The next email after the cooldown checks whether it recovered.</p>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="s-threshold" class="form-label">Failures before skipping</label>
                    <input id="s-threshold" type="number" min="1" wire:model="breaker_threshold" class="form-control">
                    @error('breaker_threshold') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="s-cooldown" class="form-label">Cooldown (seconds)</label>
                    <input id="s-cooldown" type="number" min="10" wire:model="breaker_cooldown_seconds" class="form-control">
                    @error('breaker_cooldown_seconds') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-ui.card>

        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-[15px] font-semibold">Queue workers</h2>
                    <p class="mt-1 text-[13px] text-muted">Emails are sent by background workers. More workers send in parallel, so a large batch clears faster.</p>
                </div>
                <x-ui.badge tone="neutral" dot>{{ $workers['running'] }} {{ str('worker')->plural($workers['running']) }} now</x-ui.badge>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                <label @class([
                    'flex cursor-pointer flex-col gap-1 rounded-xl border p-3 text-sm transition-colors',
                    'border-accent bg-accent-soft' => $queue_mode === 'auto',
                    'border-line hover:bg-surface-2' => $queue_mode !== 'auto',
                ])>
                    <span class="flex items-center gap-2 font-medium">
                        <input type="radio" wire:model.live="queue_mode" value="auto" class="form-check-input"> Auto
                    </span>
                    <span class="text-[12.5px] text-muted">One worker per CPU core, at most {{ $workers['max'] }}. This server has {{ $workers['cores'] }} {{ str('core')->plural($workers['cores']) }}, so auto runs {{ $workers['auto'] }}.</span>
                </label>
                <label @class([
                    'flex cursor-pointer flex-col gap-1 rounded-xl border p-3 text-sm transition-colors',
                    'border-accent bg-accent-soft' => $queue_mode === 'manual',
                    'border-line hover:bg-surface-2' => $queue_mode !== 'manual',
                ])>
                    <span class="flex items-center gap-2 font-medium">
                        <input type="radio" wire:model.live="queue_mode" value="manual" class="form-check-input"> Manual
                    </span>
                    <span class="text-[12.5px] text-muted">Always run the number of workers you choose.</span>
                </label>
            </div>

            @if ($queue_mode === 'manual')
                <div class="mt-4 sm:w-1/2">
                    <label for="s-workers" class="form-label">Number of workers</label>
                    <input id="s-workers" type="number" min="1" max="{{ $workers['limit'] }}" wire:model="queue_workers_manual" class="form-control">
                    @error('queue_workers_manual') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
            @endif

            <p class="mt-3 text-[12.5px] text-muted">Each worker uses roughly 80 MB of memory. Changes apply within a minute.</p>
            @unless ($workers['viaScheduler'])
                <p class="mt-3 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[12.5px] text-warn">
                    Workers are started by your own process manager here (systemd or Supervisor), so this setting is not used.
                    On shared hosting set <code class="font-mono">MAILROUTE_QUEUE_VIA_SCHEDULER=true</code> in <code class="font-mono">.env</code>.
                </p>
            @endunless
        </x-ui.card>

        <x-ui.card>
            <h2 class="text-[15px] font-semibold">Data retention</h2>
            <div class="mt-4 sm:w-1/2">
                <label for="s-retention" class="form-label">Keep emails for (days)</label>
                <input id="s-retention" type="number" min="1" wire:model="retention_days" class="form-control">
                <p class="mt-1.5 text-[12.5px] text-muted">Older emails, attempts and attachments are deleted daily by <code class="font-mono">emails:prune</code>.</p>
                @error('retention_days') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit">Save settings</x-ui.button>
        </div>
    </form>

    {{-- Broadcasts --}}
    <form wire:submit="saveBroadcast" class="mt-8 max-w-2xl space-y-4">
        <x-ui.card>
            <h2 class="text-[15px] font-semibold">Broadcasts</h2>
            <p class="mt-1 text-[13px] text-muted">Broadcast memakai antrean dan kuota provider yang sama seperti email biasa. Setelan di sini hanya mengatur seberapa cepat penerima dimasukkan ke antrean.</p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="s-bc-window" class="form-label">Queue window per kampanye</label>
                    <input id="s-bc-window" type="number" min="1" max="5000" wire:model="broadcast_window" class="form-control">
                    <p class="mt-1.5 text-[12.5px] text-muted">Jumlah email yang boleh menunggu di antrean sekaligus.</p>
                    @error('broadcast_window') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="s-bc-rate" class="form-label">Maksimal per menit <span class="font-normal text-muted">(opsional)</span></label>
                    <input id="s-bc-rate" type="number" min="1" wire:model="broadcast_per_minute" class="form-control" placeholder="kosong = secepat provider">
                    <p class="mt-1.5 text-[12.5px] text-muted">Batas global kecuali kampanye punya batas sendiri.</p>
                    @error('broadcast_per_minute') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4 sm:w-1/2">
                <label for="s-bc-contacts" class="form-label">Hapus kontak unsubscribe setelah (hari)</label>
                <input id="s-bc-contacts" type="number" min="1" max="3650" wire:model="contact_retention_days" class="form-control" placeholder="kosong = simpan selamanya">
                <p class="mt-1.5 text-[12.5px] text-muted">Dijalankan oleh <code class="font-mono">emails:prune</code> setiap hari. Kontak berstatus berlangganan tidak pernah dihapus.</p>
                @error('contact_retention_days') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>

            <div class="mt-4">
                <label for="s-bc-footer" class="form-label">Baris footer kepatuhan <span class="font-normal text-muted">(opsional)</span></label>
                <input id="s-bc-footer" wire:model="broadcast_footer" class="form-control" placeholder="PT Contoh Nusantara, Jl. Contoh 1, Jakarta">
                <p class="mt-1.5 text-[12.5px] text-muted">Ditambahkan bersama tautan berhenti berlangganan kalau body template tidak memuatnya sendiri.</p>
                @error('broadcast_footer') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        <div class="flex justify-end">
            <x-ui.button type="submit">Save broadcast settings</x-ui.button>
        </div>
    </form>

    {{-- Inbox --}}
    <form wire:submit="saveInbox" class="mt-8 max-w-2xl space-y-4">
        <x-ui.card>
            <h2 class="text-[15px] font-semibold">Inbox</h2>
            <div class="mt-4 sm:w-1/2">
                <label for="s-inbound-days" class="form-label">Keep received mail for (days)</label>
                <input id="s-inbound-days" type="number" min="1" max="3650" wire:model="inbound_retention_days" class="form-control" placeholder="Empty = forever">
                <p class="mt-1.5 text-[12.5px] text-muted">Applies to all received mail, starred too. The trash is emptied after {{ \App\Models\InboundEmail::TRASH_DAYS }} days either way.</p>
                @error('inbound_retention_days') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>
            <div class="mt-4">
                <label for="s-telegram" class="form-label">Telegram bot token <span class="font-normal text-muted">(optional)</span></label>
                <input id="s-telegram" wire:model="telegram_bot_token" type="password" class="form-control font-mono text-[13px]" autocomplete="new-password"
                       placeholder="{{ $hasTelegramToken ? 'Saved (encrypted). Leave blank to keep it.' : '' }}">
                <p class="mt-1.5 text-[12.5px] text-muted">Sends new-mail notifications to the chat ID set on each mailbox.</p>
                @error('telegram_bot_token') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>
        </x-ui.card>

        <div class="flex flex-wrap justify-end gap-2">
            @if ($hasTelegramToken)
                <x-ui.button variant="ghost" wire:click="forgetTelegramToken" wire:confirm="Remove the bot token and stop all notifications?" class="mr-auto text-bad hover:bg-bad-soft hover:text-bad">Remove bot token</x-ui.button>
            @endif
            <x-ui.button type="submit">Save inbox settings</x-ui.button>
        </div>
    </form>

    {{-- Sign-in captcha --}}
    <form wire:submit="saveCaptcha" class="mt-8 max-w-2xl">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-[15px] font-semibold">Sign-in captcha</h2>
                    <p class="mt-1 text-[13px] text-muted">Google reCAPTCHA on the login page, on top of the 30-minute lockout after repeated wrong passwords.</p>
                </div>
                <x-ui.badge :tone="$captchaActive ? 'ok' : 'neutral'" dot>{{ $captchaActive ? 'Active' : 'Off' }}</x-ui.badge>
            </div>

            @if ($killSwitch)
                <div class="mt-4 rounded-xl border border-warn/30 bg-warn-soft px-4 py-3 text-[13px] text-warn">
                    <code class="font-mono">MAILROUTE_CAPTCHA_DISABLED=true</code> is set on the server, so the captcha is not shown regardless of this setting.
                </div>
            @endif

            <div class="mt-5">
                <span class="form-label">Mode</span>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    @foreach ([
                        'off' => ['Off', 'No captcha on sign-in.'],
                        'v2' => ['reCAPTCHA v2', '"I\'m not a robot" checkbox.'],
                        'v3' => ['reCAPTCHA v3', 'Invisible, scores each sign-in.'],
                    ] as $value => [$label, $desc])
                        <label @class([
                            'flex cursor-pointer flex-col gap-1 rounded-xl border p-3 text-sm transition-colors',
                            'border-accent bg-accent-soft' => $captcha_mode === $value,
                            'border-line hover:bg-surface-2' => $captcha_mode !== $value,
                        ])>
                            <span class="flex items-center gap-2 font-medium">
                                <input type="radio" wire:model.live="captcha_mode" value="{{ $value }}" class="form-check-input"> {{ $label }}
                            </span>
                            <span class="text-[12.5px] text-muted">{{ $desc }}</span>
                        </label>
                    @endforeach
                </div>
                @error('captcha_mode') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
            </div>

            @if ($captcha_mode !== 'off')
                <div class="mt-5 space-y-4">
                    <p class="rounded-xl bg-surface-2 px-4 py-3 text-[12.5px] leading-relaxed text-muted">
                        Create keys at <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer" class="text-accent hover:underline">google.com/recaptcha/admin</a>.
                        Pick <strong class="text-ink">{{ $captcha_mode === 'v2' ? 'reCAPTCHA v2 → "I\'m not a robot" Checkbox' : 'reCAPTCHA v3 (score based)' }}</strong>
                        and add the domain <strong class="text-ink">{{ request()->getHost() }}</strong>. v2 and v3 keys are not interchangeable.
                    </p>
                    <div>
                        <label for="cap-site" class="form-label">Site key</label>
                        <input id="cap-site" wire:model="captcha_site_key" class="form-control font-mono text-[13px]" autocomplete="off" spellcheck="false">
                        @error('captcha_site_key') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="cap-secret" class="form-label">Secret key</label>
                        <input id="cap-secret" wire:model="captcha_secret" type="password" class="form-control font-mono text-[13px]" autocomplete="new-password"
                               placeholder="{{ $hasSecret ? 'Saved (encrypted). Leave blank to keep it.' : '' }}">
                        @error('captcha_secret') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                    </div>
                    @if ($captcha_mode === 'v3')
                        <div class="sm:w-1/2">
                            <label for="cap-score" class="form-label">Minimum score</label>
                            <input id="cap-score" wire:model="captcha_min_score" type="number" step="0.1" min="0.1" max="0.9" class="form-control">
                            <p class="mt-1.5 text-[12.5px] text-muted">0.1 lets almost everyone in, 0.9 is strict. 0.5 is Google's suggested start.</p>
                            @error('captcha_min_score') <p class="mt-1.5 text-[13px] text-bad">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <p class="text-[12.5px] text-muted">
                        Locked out by a wrong key? Run <code class="font-mono text-ink">php artisan app:captcha-off</code> on the server,
                        or set <code class="font-mono text-ink">MAILROUTE_CAPTCHA_DISABLED=true</code> in <code class="font-mono">.env</code>.
                    </p>
                </div>
            @endif

            <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-line pt-4">
                @if ($hasSecret)
                    <x-ui.button variant="ghost" wire:click="forgetCaptchaSecret" wire:confirm="Remove the saved secret key and turn the captcha off?" class="mr-auto text-bad hover:bg-bad-soft hover:text-bad">Remove keys</x-ui.button>
                @endif
                <x-ui.button type="submit">Save captcha</x-ui.button>
            </div>
        </x-ui.card>
    </form>
</div>
