<?php

namespace App\Rules\Identity;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class SupportedLocale
{
    public static function rule(): Exists
    {
        return Rule::exists('managed_languages', 'code')->where('active', true);
    }
}
