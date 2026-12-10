<?php

namespace App\Enums\TranslationManagement;

enum TranslationStatus: string
{
    case Missing = 'missing';
    case Draft = 'draft';
    case MachineTranslated = 'machine_translated';
    case NeedsReview = 'needs_review';
    case Approved = 'approved';
    case Published = 'published';
    case Outdated = 'outdated';
    case Rejected = 'rejected';

    public function can(TranslationTransition $transition): bool
    {
        return match ($transition) {
            TranslationTransition::Review => in_array($this, [self::Draft, self::MachineTranslated], true),
            TranslationTransition::Approve => $this === self::NeedsReview,
            TranslationTransition::Reject => in_array($this, [self::NeedsReview, self::Approved], true),
            TranslationTransition::Publish => $this === self::Approved,
            TranslationTransition::Restore, TranslationTransition::Reset => true,
        };
    }

    public function protectsFromImport(): bool
    {
        return in_array($this, [self::NeedsReview, self::Approved, self::Published], true);
    }
}
