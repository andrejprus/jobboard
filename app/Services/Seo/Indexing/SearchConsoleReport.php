<?php

namespace App\Services\Seo\Indexing;

enum SearchConsoleReport: string
{
    case Query = 'query';
    case Page = 'page';
    case Country = 'country';
    case Device = 'device';
    case Sitemaps = 'sitemaps';
}
