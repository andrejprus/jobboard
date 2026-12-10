<?php

namespace App\Enums\Users;

enum AccountStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}
