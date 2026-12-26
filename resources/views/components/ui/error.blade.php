@props(['for', 'class' => 'mt-1.5 text-[13px]'])

{{-- Pairs with @invalid() on the field, which points aria-describedby at this id. --}}
@error($for)
    <p id="{{ \App\Support\FieldError::id($for) }}" role="alert" class="{{ $class }} text-bad">{{ $message }}</p>
@enderror
