<?php

namespace App\Enums\Users;

enum PrivacyRequestKind: string
{
    case Export = 'export';
    case Deletion = 'deletion';
}
