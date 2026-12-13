<?php

namespace App\Enums\Seo;

use App\Enums\HasValues;

enum SeoRedirectStatus: int
{
    use HasValues;

    case MovedPermanently = 301;
    case Found = 302;
    case TemporaryRedirect = 307;
    case PermanentRedirect = 308;
}
