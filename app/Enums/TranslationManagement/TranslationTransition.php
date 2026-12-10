<?php

namespace App\Enums\TranslationManagement;

use App\Enums\Localization\TranslationPermission;

enum TranslationTransition: string
{
    case Review = 'review';
    case Approve = 'approve';
    case Reject = 'reject';
    case Publish = 'publish';
    case Restore = 'restore';
    case Reset = 'reset';

    public function permission(): TranslationPermission
    {
        return match ($this) {
            self::Review => TranslationPermission::Edit,
            self::Reject => TranslationPermission::Review,
            self::Approve => TranslationPermission::Approve,
            self::Publish, self::Reset => TranslationPermission::Publish,
            self::Restore => TranslationPermission::Restore,
        };
    }
}
