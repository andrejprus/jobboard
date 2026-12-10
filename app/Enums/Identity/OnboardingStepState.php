<?php

namespace App\Enums\Identity;

enum OnboardingStepState: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Skipped = 'skipped';
    case Submitted = 'submitted';
    case Unavailable = 'unavailable';

    public function resolved(): bool
    {
        return $this !== self::Pending;
    }
}
