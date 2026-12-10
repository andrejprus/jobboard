<?php

namespace App\Enums\Interviews;

enum InterviewStatus: string
{
    case Invited = 'invited';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case RescheduleRequested = 'reschedule_requested';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public const array UPCOMING = [self::Invited, self::Accepted, self::RescheduleRequested];

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Cancelled, self::Completed => [],
            default => [...self::UPCOMING, self::Declined, self::Cancelled, self::Completed],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
