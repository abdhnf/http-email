{{-- The fields of WritesMail. --}}
<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <div>
        <label for="r-to" class="ui-label">To</label>
        <input id="r-to" wire:model="to" @invalid('to') class="ui-field" autocomplete="off" placeholder="Separate addresses with a comma">
        <x-ui.error for="to" />
    </div>
    <div>
        <label for="r-cc" class="ui-label">Cc</label>
        <input id="r-cc" wire:model="cc" @invalid('cc') class="ui-field" autocomplete="off">
        <x-ui.error for="cc" />
    </div>
</div>
<div>
    <label for="r-subject" class="ui-label">Subject</label>
    <input id="r-subject" wire:model="subject" @invalid('subject') class="ui-field" autocomplete="off">
    <x-ui.error for="subject" />
</div>
<div>
    <x-ui.editor id="r-body" model="body" label="Message" hide-label :source="false" placeholder="Write your message" height="14rem" :autofocus="$focus" />
    <x-ui.error for="body" />
</div>
<x-ui.attachments :files="$files" :max-file="$this::maxAttachmentFileBytes()" :max-total="$this::maxAttachmentBytes()" />
@if ($viaOptions)
    <div>
        <label for="r-via" class="ui-label">Send via</label>
        <x-ui.select id="r-via" wire:model="via" :options="$viaOptions" />
        <p class="mt-1.5 text-sm text-muted-foreground">A provider you choose is the only one used. One that usually sends for another domain works only if this domain is verified there too.</p>
        <x-ui.error for="via" />
    </div>
@endif
