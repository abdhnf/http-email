<div class="mx-auto max-w-4xl">
    <a href="{{ route('inbox') }}" wire:navigate class="mb-5 inline-flex items-center gap-1 text-sm text-muted-foreground pointer-coarse:mb-2 pointer-coarse:min-h-11 hover:text-foreground">
        <x-ui.icon name="chevron-left" class="size-3.5" />
        Inbox
    </a>

    <x-ui.page-header title="New email" description="Sent from a mailbox, so the answer arrives in the inbox." />

    <form wire:submit="send">
        <x-ui.card>
            <div class="space-y-4">
                <div>
                    @if ($mailboxes->count() > 1)
                        <label for="r-mailbox" class="ui-label">From</label>
                        <x-ui.select id="r-mailbox" wire:model.live="mailbox" :options="$mailboxes->mapWithKeys(fn ($m) => [$m->id => $m->sender()])->all()" />
                    @else
                        <p class="text-sm text-muted-foreground">From {{ $mailboxes->first()?->sender() }}</p>
                    @endif
                </div>
                @include('livewire.inbox.fields', ['focus' => false])
            </div>

            <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                <x-ui.button variant="secondary" :href="route('inbox')">Discard</x-ui.button>
                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="send"><x-ui.icon name="send" /> Send email</x-ui.button>
            </div>
        </x-ui.card>
    </form>
</div>
