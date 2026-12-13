<?php

namespace App\Enums\Seo;

use App\Enums\HasValues;

enum SeoSection: string
{
    use HasValues;

    case Settings = 'settings';
    case Templates = 'templates';
    case Metadata = 'metadata';
    case Landings = 'landings';
    case Redirects = 'redirects';
}
