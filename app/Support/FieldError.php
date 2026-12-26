<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Ties a form field to its validation message, so assistive technology reads them together. */
final class FieldError
{
    public static function id(string $field): string
    {
        return 'err-'.Str::slug(str_replace(['.', '*'], ['-', 'any'], $field));
    }

    /** Attributes for the field itself. $help is the id of a permanent hint, if the field has one. */
    public static function attributes(bool $invalid, string $field, ?string $help = null): HtmlString
    {
        $describedBy = trim(($help ?? '').' '.($invalid ? self::id($field) : ''));

        return new HtmlString(trim(
            ($invalid ? 'aria-invalid="true" ' : '')
            .($describedBy !== '' ? 'aria-describedby="'.e($describedBy).'"' : '')
        ));
    }
}
