<?php

namespace App\Enums\Jobs;

enum ApplicationMethod: string
{
    case Internal = 'internal';
    case External = 'external';
}
