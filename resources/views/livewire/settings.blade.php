@php $tabs = ['sending' => 'Sending', 'broadcasts' => 'Broadcasts', 'inbox' => 'Inbox', 'sign-in' => 'Sign-in']; @endphp
<div class="mx-auto max-w-3xl" x-data="uiTabs({{ Js::from(array_keys($tabs)) }})">
    <x-ui.page-header title="Router settings" description="Each card is saved with its own button." />

    <x-ui.tab-list ground class="mb-4" label="Settings" :$tabs />

    <x-ui.tab-panel name="sending" first>
    <form wire:submit="save">
        <x-ui.card class="space-y-6">
            <section>
                <h2 class="text-base">Sending</h2>
                <div class="mt-4">
                    <label for="s-from" class="ui-label">Default from address</label>
                    <input id="s-from" wire:model="default_from" @invalid('default_from') class="ui-field" placeholder="Acme <noreply@acme.com>">
                    <p class="mt-1.5 text-sm text-muted-foreground">Used when an API request leaves out <code class="font-mono">from</code>, and prefilled for test emails.</p>
                    <x-ui.error for="default_from" />
                </div>
            </section>

            <section class="border-t border-border pt-6">
                <h2 class="text-base">Failover</h2>
                <p class="mt-1 text-sm text-muted-foreground">After this many failures in a row, a provider is skipped for the cooldown period. The next email after the cooldown checks whether it recovered.</p>
                <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label for="s-threshold" class="ui-label">Failures before skipping</label>
                        <x-ui.number id="s-threshold" min="1" wire:model="breaker_threshold" />
                        <x-ui.error for="breaker_threshold" />
                    </div>
                    <div>
                        <label for="s-cooldown" class="ui-label">Cooldown (seconds)</label>
                        <x-ui.number id="s-cooldown" min="10" wire:model="breaker_cooldown_seconds" />
                        <x-ui.error for="breaker_cooldown_seconds" />
                    </div>
                </div>
            </section>

            <section class="border-t border-border pt-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base">Queue workers</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Emails are sent by background workers. More workers send in parallel, so a large batch clears faster.</p>
                    </div>
                    <x-ui.badge tone="neutral"><span class="ui-dot" aria-hidden="true"></span>{{ $workers['running'] }} {{ str('worker')->plural($workers['running']) }} now</x-ui.badge>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label class="ui-choice flex-col gap-1 p-3">
                        <span class="flex items-center gap-2">
                            <input type="radio" wire:model.live="queue_mode" value="auto" class="ui-check"> Auto
                        </span>
                        <span class="text-sm text-muted-foreground">One worker per CPU core, at most {{ $workers['max'] }}. This server has {{ $workers['cores'] }} {{ str('core')->plural($workers['cores']) }}, so auto runs {{ $workers['auto'] }}.</span>
                    </label>
                    <label class="ui-choice flex-col gap-1 p-3">
                        <span class="flex items-center gap-2">
                            <input type="radio" wire:model.live="queue_mode" value="manual" class="ui-check"> Manual
                        </span>
                        <span class="text-sm text-muted-foreground">Always run the number of workers you choose.</span>
                    </label>
                </div>

                @if ($queue_mode === 'manual')
                    <div class="mt-4 sm:w-1/2">
                        <label for="s-workers" class="ui-label">Number of workers</label>
                        <x-ui.number id="s-workers" min="1" max="{{ $workers['limit'] }}" wire:model="queue_workers_manual" />
                        <x-ui.error for="queue_workers_manual" />
                    </div>
                @endif

                <p class="mt-3 text-sm text-muted-foreground">Each worker uses roughly 80 MB of memory. Changes apply within a minute.</p>
                @unless ($workers['viaScheduler'])
                    <p class="mt-3 ui-alert bg-warn-soft text-warn">
                        Workers are started by your own process manager here (systemd or Supervisor), so this setting is not used.
                        On shared hosting set <code class="font-mono">MAILROUTE_QUEUE_VIA_SCHEDULER=true</code> in <code class="font-mono">.env</code>.
                    </p>
                @endunless
            </section>

            <section class="border-t border-border pt-6">
                <h2 class="text-base">Data retention</h2>
                <div class="mt-4 sm:w-1/2">
                    <label for="s-retention" class="ui-label">Keep emails for (days)</label>
                    <x-ui.number id="s-retention" min="1" wire:model="retention_days" />
                    <p class="mt-1.5 text-sm text-muted-foreground">Older emails, attempts and attachments are deleted daily by <code class="font-mono">emails:prune</code>.</p>
                    <x-ui.error for="retention_days" />
                </div>
            </section>

            <div class="flex justify-end border-t border-border pt-4">
                <x-ui.button type="submit">Save settings</x-ui.button>
            </div>
        </x-ui.card>
    </form>

    </x-ui.tab-panel>

    <x-ui.tab-panel name="broadcasts">
    <form wire:submit="saveBroadcast">
        <x-ui.card>
            <h2 class="text-base">Broadcasts</h2>
            <p class="mt-1 text-sm text-muted-foreground">Broadcasts share the queue and provider quotas with every other email. These settings only control how fast recipients are queued.</p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="s-bc-window" class="ui-label">Queue window per broadcast</label>
                    <x-ui.number id="s-bc-window" min="1" max="5000" wire:model="broadcast_window" />
                    <p class="mt-1.5 text-sm text-muted-foreground">How many emails one broadcast may keep waiting in the queue.</p>
                    <x-ui.error for="broadcast_window" />
                </div>
                <div>
                    <label for="s-bc-rate" class="ui-label">Limit per minute <span class="text-muted-foreground">(optional)</span></label>
                    <x-ui.number id="s-bc-rate" min="1" wire:model="broadcast_per_minute" placeholder="empty = as fast as the providers allow" />
                    <p class="mt-1.5 text-sm text-muted-foreground">Applies to every broadcast that has no limit of its own.</p>
                    <x-ui.error for="broadcast_per_minute" />
                </div>
            </div>

            <div class="mt-4 sm:w-1/2">
                <label for="s-bc-contacts" class="ui-label">Delete unsubscribed contacts after (days)</label>
                <x-ui.number id="s-bc-contacts" min="1" max="3650" wire:model="contact_retention_days" placeholder="empty = keep forever" />
                <p class="mt-1.5 text-sm text-muted-foreground">Runs daily with <code class="font-mono">emails:prune</code>. Subscribed contacts are never deleted.</p>
                <x-ui.error for="contact_retention_days" />
            </div>

            <div class="mt-4">
                <label for="s-bc-footer" class="ui-label">Compliance footer <span class="text-muted-foreground">(optional)</span></label>
                <input id="s-bc-footer" wire:model="broadcast_footer" @invalid('broadcast_footer') class="ui-field" placeholder="Company name, street address, city">
                <p class="mt-1.5 text-sm text-muted-foreground">Added with the unsubscribe link when the body does not include one.</p>
                <x-ui.error for="broadcast_footer" />
            </div>

            <div class="mt-5 flex justify-end border-t border-border pt-4">
                <x-ui.button type="submit">Save broadcast settings</x-ui.button>
            </div>
        </x-ui.card>
    </form>

    </x-ui.tab-panel>

    <x-ui.tab-panel name="inbox" class="space-y-4">
    <form wire:submit="saveInbox">
        <x-ui.card>
            <h2 class="text-base">Inbox</h2>
            <div class="mt-4 sm:w-1/2">
                <label for="s-inbound-days" class="ui-label">Keep received mail for (days)</label>
                <x-ui.number id="s-inbound-days" min="1" max="3650" wire:model="inbound_retention_days" placeholder="Empty = forever" />
                <p class="mt-1.5 text-sm text-muted-foreground">Applies to all received mail, starred too. The trash is emptied after {{ \App\Models\InboundEmail::TRASH_DAYS }} days either way.</p>
                <x-ui.error for="inbound_retention_days" />
            </div>
            <div class="mt-4">
                <label for="s-telegram" class="ui-label">Telegram bot token <span class="text-muted-foreground">(optional)</span></label>
                <input id="s-telegram" wire:model="telegram_bot_token" @invalid('telegram_bot_token') type="password" class="ui-field font-mono text-sm" autocomplete="new-password"
                       placeholder="{{ $hasTelegramToken ? 'Saved (encrypted). Leave blank to keep it.' : '' }}">
                <p class="mt-1.5 text-sm text-muted-foreground">Sends new-mail notifications to the chat and topic set on each mailbox.</p>
                <x-ui.error for="telegram_bot_token" />
            </div>
            <div class="mt-4">
                <label for="s-alert-chat" class="ui-label">Chat ID for system alerts <span class="text-muted-foreground">(optional)</span></label>
                <div class="flex flex-wrap gap-2">
                    <input id="s-alert-chat" wire:model="alert_telegram_chat_id" @invalid('alert_telegram_chat_id', 's-alert-chat-help') class="ui-field min-w-0 flex-1 basis-48 font-mono text-sm" autocomplete="off">
                    <x-ui.button variant="secondary" wire:click="testAlertChat" wire:loading.attr="disabled" wire:target="testAlertChat">
                        <span wire:loading.remove wire:target="testAlertChat">Send test message</span>
                        <span wire:loading wire:target="testAlertChat">Sending…</span>
                    </x-ui.button>
                </div>
                <div id="s-alert-chat-help" class="mt-1.5 space-y-1.5 text-sm text-muted-foreground">
                    <p>One message when the Worker is silent, mail is held back for over {{ \App\Inbound\WorkerStatus::SILENT_AFTER_MINUTES }} minutes or lands in <code class="font-mono">failed/</code>, and one when it is solved. Uses the bot above. Empty = off.</p>
                    <p>A group ID starts with a minus sign. It changes when the group becomes a supergroup, for example when you turn on Topics. In a group with Topics, alerts go to General.</p>
                </div>
                <x-ui.error for="alert_telegram_chat_id" />
                <x-ui.outcome :result="$alertTest" class="mt-3" />
            </div>

            <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                @if ($hasTelegramToken)
                    <x-ui.button variant="ghost" wire:click="forgetTelegramToken" wire:confirm="Remove the bot token and stop all notifications?" class="mr-auto text-bad">Remove bot token</x-ui.button>
                @endif
                <x-ui.button type="submit">Save inbox settings</x-ui.button>
            </div>
        </x-ui.card>
    </form>

    @if ($isOwner)
        <form wire:submit="saveMiniApp">
            <x-ui.card>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 basis-72">
                        <h2 class="text-base">Telegram Mini App</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Members of a mailbox read its mail inside Telegram. Roles and membership count there as they do here.</p>
                    </div>
                    <x-ui.badge :tone="$miniApp->available() ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $miniApp->available() ? 'On' : 'Off' }}</x-ui.badge>
                </div>
                <label class="ui-choice mt-5 items-start gap-2.5 p-3">
                    <input type="checkbox" wire:model="mini_app_enabled" @invalid('mini_app_enabled') class="mt-0.5 ui-check">
                    <span>Let people open it<br><span class="text-sm text-muted-foreground">Each person first connects their own Telegram account under Your account. Being in a group with the bot is not enough.</span></span>
                </label>
                <x-ui.error for="mini_app_enabled" class="mt-2 text-sm" />

                <div class="ui-well mt-4 text-sm text-muted-foreground">
                    <p>At <a href="https://t.me/BotFather" target="_blank" rel="noopener noreferrer" class="link-underline">@BotFather</a>, open the settings of {{ $miniApp->botUsername() ? '@'.$miniApp->botUsername() : 'the bot' }} and turn on its <strong class="text-foreground">Main Mini App</strong> with this address:</p>
                    <div class="mt-2 flex items-center gap-2">
                        <code class="min-w-0 flex-1 break-all font-mono text-foreground">{{ $miniAppUrl }}</code>
                        <x-ui.copy js="{{ Js::from($miniAppUrl) }}" />
                    </div>
                </div>
                @if (! str_starts_with($miniAppUrl, 'https://'))
                    <p class="ui-alert mt-4 bg-warn-soft text-warn">Telegram only opens addresses that start with https. This one comes from <code class="font-mono">APP_URL</code> on the server.</p>
                @endif
                @if ($miniApp->enabled() && ! $miniApp->available())
                    <p class="ui-alert mt-4 bg-warn-soft text-warn">The bot changed and Telegram has not said yet who it is. The Mini App stays closed until you save this again.</p>
                @elseif ($miniApp->enabled() && $miniApp->registered() === false)
                    <p class="ui-alert mt-4 bg-warn-soft text-warn">When this was last saved, the bot had no Main Mini App yet. Turn it on at @BotFather, then save again to check.</p>
                @endif
                <div class="mt-5 flex justify-end border-t border-border pt-4">
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="saveMiniApp">Save Mini App</x-ui.button>
                </div>
            </x-ui.card>
        </form>
    @endif
    </x-ui.tab-panel>

    <x-ui.tab-panel name="sign-in" class="space-y-4">
    @if ($isOwner)
        <form wire:submit="saveSignIn">
            <x-ui.card>
                <h2 class="text-base">Sign-in methods</h2>
                <p class="mt-1 text-sm text-muted-foreground">How people get into this dashboard. At least one stays on.</p>

                <div class="mt-5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <label class="ui-choice items-start gap-2.5 p-3">
                        <input type="checkbox" wire:model="password_login" @invalid('password_login') class="mt-0.5 ui-check">
                        <span>Email and password<br><span class="text-sm text-muted-foreground">Can be turned off once you have connected Google yourself.</span></span>
                    </label>
                    <label class="ui-choice items-start gap-2.5 p-3">
                        <input type="checkbox" wire:model.live="google_login" @invalid('google_login') class="mt-0.5 ui-check">
                        <span>Google<br><span class="text-sm text-muted-foreground">Only for people who already have an account under Users.</span></span>
                    </label>
                </div>
                <x-ui.error for="password_login" class="mt-2 text-sm" />

                @if ($google_login)
                    <div class="mt-5 space-y-4">
                        <div class="ui-well text-sm text-muted-foreground">
                            <p>In <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener noreferrer" class="link-underline">Google Cloud Console</a>, create an OAuth client of the type <strong class="text-foreground">Web application</strong> with this authorized redirect URI:</p>
                            <div class="mt-2 flex items-center gap-2">
                                <code class="min-w-0 flex-1 break-all font-mono text-foreground">{{ $googleCallback }}</code>
                                <x-ui.copy js="{{ Js::from($googleCallback) }}" />
                            </div>
                        </div>
                        @if (parse_url($googleCallback, PHP_URL_HOST) !== request()->getHost())
                            <p class="ui-alert bg-warn-soft text-warn">This address comes from <code class="font-mono">APP_URL</code> on the server, but you opened the dashboard at <span class="break-all">{{ request()->getHost() }}</span>. Signing in with Google only works at the address in <code class="font-mono">APP_URL</code>.</p>
                        @endif
                        <div>
                            <label for="g-id" class="ui-label">Client ID</label>
                            <input id="g-id" wire:model="google_client_id" @invalid('google_client_id') class="ui-field font-mono text-sm" autocomplete="off" spellcheck="false">
                            <x-ui.error for="google_client_id" />
                        </div>
                        <div>
                            <label for="g-secret" class="ui-label">Client secret</label>
                            <input id="g-secret" wire:model="google_client_secret" @invalid('google_client_secret') type="password" class="ui-field font-mono text-sm" autocomplete="new-password"
                                   placeholder="{{ $hasGoogleSecret ? 'Saved (encrypted). Leave blank to keep it.' : '' }}">
                            <x-ui.error for="google_client_secret" />
                        </div>
                        <p class="text-sm text-muted-foreground">
                            @if ($googleActive)
                                {{ $googleUsers }} of {{ $activeUsers }} active {{ str('user')->plural($activeUsers) }} connected Google so far.
                            @endif
                            A Gmail or Google Workspace address that matches a user is connected at the first sign-in. Anybody else connects it under <a href="{{ route('account') }}" wire:navigate class="link-underline">Your account</a>.
                            Locked out? Run <code class="font-mono text-foreground">php artisan app:password-login-on</code> on the server.
                        </p>
                    </div>
                @endif

                <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                    @if ($hasGoogleSecret)
                        <x-ui.button variant="ghost" wire:click="forgetGoogleKeys" wire:confirm="Remove the Google keys? Everybody then signs in with a password." class="mr-auto text-bad">Remove Google keys</x-ui.button>
                    @endif
                    <x-ui.button type="submit">Save sign-in methods</x-ui.button>
                </div>
            </x-ui.card>
        </form>

        <form wire:submit="saveTwoFactor">
            <x-ui.card>
                <h2 class="text-base">Two-step verification for owners</h2>
                <p class="mt-1 text-sm text-muted-foreground">Owners can do everything here, so a stolen owner password opens everything. Everybody can turn this on for themselves under <a href="{{ route('account') }}" wire:navigate class="link-underline">Your account</a>.</p>
                <label class="ui-choice mt-5 items-start gap-2.5 p-3">
                    <input type="checkbox" wire:model="require_owner_two_factor" @invalid('require_owner_two_factor') class="mt-0.5 ui-check">
                    <span>Require it for owners<br><span class="text-sm text-muted-foreground">An owner without it can only open their account page until it is set up.</span></span>
                </label>
                <x-ui.error for="require_owner_two_factor" />
                @if ($ownersWithout->isNotEmpty())
                    <p class="mt-3 text-sm text-muted-foreground">Not set up yet: {{ $ownersWithout->join(', ', ' and ') }}.</p>
                @endif
                <div class="mt-5 flex justify-end border-t border-border pt-4">
                    <x-ui.button type="submit">Save</x-ui.button>
                </div>
            </x-ui.card>
        </form>
    @endif

    <form wire:submit="saveCaptcha">
        <x-ui.card>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base">Sign-in captcha</h2>
                    <p class="mt-1 text-sm text-muted-foreground">Google reCAPTCHA on the login page, on top of the limits on wrong passwords per address and per account.</p>
                </div>
                <x-ui.badge :tone="$captchaActive ? 'ok' : 'neutral'"><span class="ui-dot" aria-hidden="true"></span>{{ $captchaActive ? 'Active' : 'Off' }}</x-ui.badge>
            </div>

            @if ($isOwner && ! $captchaActive && $passwordActive)
                <p class="ui-alert mt-4 bg-warn-soft text-warn">The captcha is not active. Repeated wrong passwords are slowed down, but nothing stops automated sign-ins from the start.</p>
            @endif

            @if ($killSwitch)
                <div class="mt-4 ui-alert bg-warn-soft text-warn">
                    <code class="font-mono">MAILROUTE_CAPTCHA_DISABLED=true</code> is set on the server, so the captcha is not shown regardless of this setting.
                </div>
            @endif

            <div class="mt-5">
                <span class="ui-label">Mode</span>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    @foreach ([
                        'off' => ['Off', 'No captcha on sign-in.'],
                        'v2' => ['reCAPTCHA v2', '"I\'m not a robot" checkbox.'],
                        'v3' => ['reCAPTCHA v3', 'Invisible, scores each sign-in.'],
                    ] as $value => [$label, $desc])
                        <label class="ui-choice flex-col gap-1 p-3">
                            <span class="flex items-center gap-2">
                                <input type="radio" wire:model.live="captcha_mode" @invalid('captcha_mode') value="{{ $value }}" class="ui-check"> {{ $label }}
                            </span>
                            <span class="text-sm text-muted-foreground">{{ $desc }}</span>
                        </label>
                    @endforeach
                </div>
                <x-ui.error for="captcha_mode" />
            </div>

            @if ($captcha_mode !== 'off')
                <div class="mt-5 space-y-4">
                    <p class="rounded-lg bg-muted px-4 py-3 text-sm text-muted-foreground">
                        Create keys at <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener noreferrer" class="link-underline">google.com/recaptcha/admin</a>.
                        Pick <strong class="text-foreground">{{ $captcha_mode === 'v2' ? 'reCAPTCHA v2 → "I\'m not a robot" Checkbox' : 'reCAPTCHA v3 (score based)' }}</strong>
                        and add the domain <strong class="text-foreground">{{ request()->getHost() }}</strong>. v2 and v3 keys are not interchangeable.
                    </p>
                    <div>
                        <label for="cap-site" class="ui-label">Site key</label>
                        <input id="cap-site" wire:model="captcha_site_key" @invalid('captcha_site_key') class="ui-field font-mono text-sm" autocomplete="off" spellcheck="false">
                        <x-ui.error for="captcha_site_key" />
                    </div>
                    <div>
                        <label for="cap-secret" class="ui-label">Secret key</label>
                        <input id="cap-secret" wire:model="captcha_secret" @invalid('captcha_secret') type="password" class="ui-field font-mono text-sm" autocomplete="new-password"
                               placeholder="{{ $hasSecret ? 'Saved (encrypted). Leave blank to keep it.' : '' }}">
                        <x-ui.error for="captcha_secret" />
                    </div>
                    @if ($captcha_mode === 'v3')
                        <div class="sm:w-1/2">
                            <label for="cap-score" class="ui-label">Minimum score</label>
                            <x-ui.number id="cap-score" wire:model="captcha_min_score" step="0.1" min="0.1" max="0.9" />
                            <p class="mt-1.5 text-sm text-muted-foreground">0.1 lets almost everyone in, 0.9 is strict. 0.5 is Google's suggested start.</p>
                            <x-ui.error for="captcha_min_score" />
                        </div>
                    @endif
                    <p class="text-sm text-muted-foreground">
                        Locked out by a wrong key? Run <code class="font-mono text-foreground">php artisan app:captcha-off</code> on the server,
                        or set <code class="font-mono text-foreground">MAILROUTE_CAPTCHA_DISABLED=true</code> in <code class="font-mono">.env</code>.
                    </p>
                </div>
            @endif

            <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                @if ($hasSecret)
                    <x-ui.button variant="ghost" wire:click="forgetCaptchaSecret" wire:confirm="Remove the saved secret key and turn the captcha off?" class="mr-auto text-bad">Remove keys</x-ui.button>
                @endif
                <x-ui.button type="submit">Save captcha</x-ui.button>
            </div>
        </x-ui.card>
    </form>
    </x-ui.tab-panel>
</div>
