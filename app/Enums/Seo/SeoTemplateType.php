<?php

namespace App\Enums\Seo;

use App\Enums\HasValues;

enum SeoTemplateType: string
{
    use HasValues;

    case Home = 'home';
    case Jobs = 'jobs';
    case Job = 'job';
    case Companies = 'companies';
    case Company = 'company';
    case Categories = 'categories';
    case Category = 'category';
    case Locations = 'locations';
    case Location = 'location';
    case Landing = 'landing';
    case Page = 'page';
}
