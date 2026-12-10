<?php

namespace App\Enums\Geography;

enum LocationKind: string
{
    case Country = 'country';
    case Region = 'region';
    case City = 'city';
}
