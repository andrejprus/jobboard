<?php

namespace App\Enums\Jobs;

use App\Enums\HasValues;

enum SalaryTaxType: string
{
    use HasValues;

    case Gross = 'gross';
    case Net = 'net';
    case Unknown = 'unknown';
}
