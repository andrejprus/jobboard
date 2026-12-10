<?php

namespace App\Enums\Jobs;

use App\Enums\HasValues;

enum JobContactVisibility: string
{
    use HasValues;

    case Hidden = 'hidden';
    case Internal = 'internal';
    case Public = 'public';
}
