@props(['name', 'first' => false])

<div role="tabpanel" id="panel-{{ $name }}" aria-labelledby="tab-{{ $name }}" x-show="tab === '{{ $name }}'" @unless ($first) x-cloak @endunless {{ $attributes }}>
    {{ $slot }}
</div>
