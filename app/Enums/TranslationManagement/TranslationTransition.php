<?php

namespace App\Enums\TranslationManagement;

enum TranslationTransition: string
{
    case Review = 'review';
    case Approve = 'approve';
    case Reject = 'reject';
    case Publish = 'publish';
    case Restore = 'restore';
    case Reset = 'reset';

    public function ability(): string
    {
        return match ($this) {
            self::Review, self::Reject => 'translations.review',
            self::Approve => 'translations.approve',
            self::Publish, self::Reset => 'translations.publish',
            self::Restore => 'translations.restore',
        };
    }
}
