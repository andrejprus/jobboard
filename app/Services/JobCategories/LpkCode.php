<?php

namespace App\Services\JobCategories;

final class LpkCode
{
    public static function k6(?string $code): ?string
    {
        return is_string($code) && preg_match('/^[0-9]{6}$/D', $code) ? substr($code, 0, 4) : null;
    }
}
