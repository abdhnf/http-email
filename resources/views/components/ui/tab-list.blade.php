@props(['tabs', 'label', 'ground' => false, 'small' => false])

{{-- $tabs: name => label. Goes with <x-ui.tab-panel> inside an element with x-data="uiTabs(names)", see resources/js/app.js. --}}
<x-ui.segmented :$ground :$small role="tablist" aria-label="{{ $label }}" x-on:keydown="key($event)" {{ $attributes }}>
    @foreach ($tabs as $name => $title)
        <button type="button" role="tab" id="tab-{{ $name }}" aria-controls="panel-{{ $name }}" x-on:click="show('{{ $name }}')"
                aria-selected="{{ $loop->first ? 'true' : 'false' }}" :aria-selected="tab === '{{ $name }}'" :tabindex="tab === '{{ $name }}' ? 0 : -1">{{ $title }}</button>
    @endforeach
</x-ui.segmented>
