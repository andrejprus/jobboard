<?php

namespace App\Enums\Seo;

enum IndexingType: string
{
    case Updated = 'URL_UPDATED';
    case Deleted = 'URL_DELETED';
}
