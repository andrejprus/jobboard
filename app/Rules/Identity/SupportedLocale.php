<?php

namespace App\Rules\Identity;

use App\Models\Localization\ManagedLocale;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class SupportedLocale
{
    public const MAX_LENGTH = ManagedLanguage::MAX_CODE_LENGTH;

    public static function rule(): Exists
    {
        return Rule::exists(ManagedLocale::class, 'code')->where('active', true);
    }
}
