<?php

namespace App\Enums\Identity;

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
    case Translator = 'translator';
    case TranslationReviewer = 'translation_reviewer';
    case TranslationManager = 'translation_manager';
}
