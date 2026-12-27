{{-- A number field with − and +. Every attribute belongs to the input; the arrow keys work as usual. --}}
<div class="ui-number" x-data="uiNumber" x-on:pointerup.window="release()" x-on:pointercancel.window="release()">
    <input type="number" x-ref="input" {{ $attributes->class('ui-field') }} @if ($field = $attributes->wire('model')->value()) @invalid($field) @endif>
    <span class="ui-number-steps" aria-hidden="true">
        <button type="button" tabindex="-1" x-on:pointerdown.prevent="hold(-1)" @disabled($attributes->get('disabled'))><x-ui.icon name="minus" /></button>
        <button type="button" tabindex="-1" x-on:pointerdown.prevent="hold(1)" @disabled($attributes->get('disabled'))><x-ui.icon name="plus" /></button>
    </span>
</div>
