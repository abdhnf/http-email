@props(['email', 'options' => [], 'canSend' => false])

{{-- Why a message from the inbox has not left, and another try. $options: see App\Routing\SendVia, empty when the user may not choose. --}}
<div {{ $attributes->class('ui-alert bg-bad-soft text-bad') }}>
    <p>{{ $email->failed_reason }}</p>
    @if ($canSend && $email->status === 'failed')
        <div class="mt-3 flex flex-wrap items-center gap-2 text-foreground">
            @if ($options)
                <x-ui.select :id="'again-'.$email->id" wire:model="again.{{ $email->id }}" label="Send via" class="min-w-0 flex-1 basis-56" :options="$options" />
            @endif
            <x-ui.button variant="secondary" wire:click="sendAgain('{{ $email->id }}')" wire:loading.attr="disabled" wire:target="sendAgain"><x-ui.icon name="refresh" /> Send again</x-ui.button>
        </div>
    @endif
</div>
