<?php

namespace App\Services\Companies;

use Illuminate\Support\Str;

final class CompanySlug
{
    public static function forName(string $name, int $suffixLength = 5): string
    {
        return (rtrim(Str::limit(Str::slug($name), 190, ''), '-') ?: 'company').'-'.Str::lower(Str::random($suffixLength));
    }
}
