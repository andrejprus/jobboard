<?php

namespace App\Support\Settings;

use Illuminate\Support\Arr;

final class ReferenceSearchTerms
{
    public static function flatten(array $terms): string
    {
        return implode("\x1f", array_unique(array_filter(Arr::flatten($terms), is_string(...))));
    }
}
