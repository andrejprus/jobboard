<?php

namespace App\Support\Cabinets;

/**
 * Administrator levels stored in `users.admin_level`. The abilities of each level live in
 * config/cabinets.php (`admin.levels`); an admin without a level holds no ability at all.
 */
enum AdminLevel: string
{
    case Owner = 'owner';
    case Moderator = 'moderator';
    case Technical = 'technical';
    case Analyst = 'analyst';
}
