<?php

namespace App\Enums\CompanyTeams;

enum CompanyMembershipStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Suspended = 'suspended';
    case Inactive = 'inactive';
    case Removed = 'removed';
}
