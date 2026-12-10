<?php

namespace App\Enums\Companies;

enum CompanySize: string
{
    case UnderTen = '0-9';
    case TenToFortyNine = '10-49';
    case FiftyToTwoHundredFortyNine = '50-249';
    case AtLeastTwoHundredFifty = '250-plus';

    public static function code(?string $size): ?string
    {
        return $size === null ? null : self::tryFrom($size)?->value;
    }
}
