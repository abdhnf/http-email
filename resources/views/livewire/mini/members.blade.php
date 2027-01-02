<div data-mini-back="{{ route('mini.mailboxes') }}">
    <form wire:submit="save" x-data="miniAccess">
        <h1 class="break-all text-xl leading-tight">{{ $mailbox->address }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">A change counts at once, also for an inbox that is open. Members see in their inbox who was added and by whom. Somebody you remove is told too.</p>

        <ul class="mini-list mt-4 divide-y divide-border">
            @foreach ($people as $person)
                <li wire:key="p-{{ $person->id }}" class="flex flex-col gap-2 px-4 py-3 min-[480px]:flex-row min-[480px]:items-center min-[480px]:gap-3">
                    <label for="access-{{ $person->id }}" class="min-w-0 flex-1">
                        <span class="block break-words">{{ $person->name }}</span>
                        <span class="block break-words text-sm text-muted-foreground">{{ $person->email }}@unless ($person->can('view_inbox')) · role cannot open the inbox @endunless</span>
                    </label>
                    <x-ui.select :id="'access-'.$person->id" wire:model="access.{{ $person->id }}" class="w-full shrink-0 min-[480px]:w-44" :options="$this::ACCESS" />
                </li>
            @endforeach
        </ul>
        <x-ui.error for="access.*" />

        <div class="mt-4 space-y-2">
            <x-ui.button type="submit" size="lg" class="mini-main w-full" x-data="miniMain" wire:loading.attr="disabled" wire:target="save">Save changes</x-ui.button>
            <x-ui.button size="lg" variant="secondary" class="w-full" x-on:click="discard" data-mini-discard>Cancel</x-ui.button>
        </div>
    </form>
</div>
