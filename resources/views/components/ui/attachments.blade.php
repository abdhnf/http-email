@props(['files' => [], 'model' => 'files', 'maxFile', 'maxTotal'])

{{-- For components with App\Livewire\Concerns\WithAttachments, inside their form. --}}
<div x-data="attachments({ model: '{{ $model }}', maxBytes: {{ (int) $maxFile }}, maxLabel: '{{ Number::fileSize($maxFile) }}' })" {{ $attributes }}>
    <div class="ui-attach" :class="over && 'is-over'">
        <x-ui.button variant="secondary" size="sm" x-on:click="$refs.input.click()" x-bind:disabled="uploading !== ''"><x-ui.icon name="paperclip" /> Attach files</x-ui.button>
        <input type="file" multiple hidden x-ref="input" x-on:change="add($el.files)" aria-label="Attach files">
        <span class="text-xs text-muted-foreground" x-show="!over"><span class="pointer-coarse:hidden">or drop them here. </span>{{ $maxFile < $maxTotal ? 'Up to '.Number::fileSize($maxFile).' each, '.Number::fileSize($maxTotal).' together.' : 'Up to '.Number::fileSize($maxTotal).' together.' }}</span>
        <span class="text-xs" x-show="over" x-cloak>Drop to attach</span>
    </div>

    @if ($files !== [])
        <ul class="mt-2 flex flex-wrap gap-2" aria-label="Attached files">
            @foreach ($files as $file)
                <li wire:key="file-{{ $file->getFilename() }}" class="inline-flex min-h-9 max-w-full items-center gap-2 rounded-md border border-border pl-3 text-sm">
                    <x-ui.icon name="paperclip" class="size-4 shrink-0 text-muted-foreground" />
                    <span class="truncate">{{ $file->getClientOriginalName() }}</span>
                    <span class="shrink-0 text-muted-foreground">{{ Number::fileSize($file->getSize()) }}</span>
                    <button type="button" x-on:click="$wire.removeUpload('{{ $model }}', @js($file->getFilename()))" class="ui-icon-btn" aria-label="Remove {{ $file->getClientOriginalName() }}"><x-ui.icon name="x" class="size-4" /></button>
                </li>
            @endforeach
        </ul>
    @endif

    <p x-show="uploading" x-cloak class="mt-2 text-sm text-muted-foreground" role="status"><span x-text="`Uploading ${uploading}`"></span> <span class="tabular-nums" aria-hidden="true" x-text="`${progress}%`"></span></p>
    <template x-for="problem in problems" :key="problem"><p class="mt-1.5 text-xs text-bad" role="alert" x-text="problem"></p></template>
    <x-ui.error :for="$model" />
</div>
