<div data-mini-back="{{ route('mini.inbox') }}">
    <form wire:submit="send" x-data="miniComposer(true)">
        <h1 class="text-xl leading-tight">New email</h1>

        <div class="mt-4 space-y-4">
            <div>
                @if ($mailboxes->count() > 1)
                    <label for="m-mailbox" class="ui-label">From</label>
                    <x-ui.select id="m-mailbox" wire:model.live="mailbox" :options="$mailboxes->mapWithKeys(fn ($m) => [$m->id => $m->address])->all()" />
                @else
                    <p class="break-words text-sm text-muted-foreground">From {{ $mailboxes->first()?->sender() }}</p>
                @endif
            </div>
            @include('livewire.mini.fields', ['focus' => false])
        </div>

        <div class="mt-4 space-y-2">
            <x-ui.button type="submit" size="lg" class="mini-main w-full" x-data="miniMain" wire:loading.attr="disabled" wire:target="send">Send email</x-ui.button>
            <x-ui.button size="lg" variant="secondary" class="w-full" x-on:click="discard" data-mini-discard>Discard</x-ui.button>
        </div>
    </form>
</div>
