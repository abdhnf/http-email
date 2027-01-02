@props(['notices'])

{{-- Changes to the members of the user's mailboxes, until dismissed. Needs dismissNotices() from ListsThreads. --}}
@if ($notices->isNotEmpty())
    <section wire:key="member-notices" aria-label="Changes to mailbox members" {{ $attributes->class('ui-alert bg-warn-soft text-warn flex flex-col gap-3 sm:flex-row sm:items-start') }}>
        <ul class="min-w-0 flex-1 space-y-1.5">
            @foreach ($notices as $notice)
                <li wire:key="notice-{{ $notice->id }}" class="break-words">{{ $notice->sentence() }} <span class="whitespace-nowrap">{{ \App\Support\Clock::show($notice->created_at) }}</span></li>
            @endforeach
        </ul>
        {{-- Up to the last one on screen: a newer one has not been read yet. --}}
        <x-ui.button variant="secondary" size="sm" class="shrink-0 self-start" wire:click="dismissNotices({{ $notices->last()->id }})" wire:loading.attr="disabled" wire:target="dismissNotices">Dismiss</x-ui.button>
    </section>
@endif
