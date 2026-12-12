<?php

namespace App\Enums\JobCategories;

enum OccupationAliasKind: string
{
    case Exact = 'exact';
    case Alternative = 'alternative';
    case Abbreviation = 'abbreviation';
    case Historical = 'historical';
    case Local = 'local';
}
