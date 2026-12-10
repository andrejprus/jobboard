<?php

namespace App\Enums\Interviews;

enum InterviewResponse: string
{
    case Accepted = 'accepted';
    case Declined = 'declined';
    case RescheduleRequested = 'reschedule_requested';

    public function targetStatus(): InterviewStatus
    {
        return match ($this) {
            self::Accepted => InterviewStatus::Accepted,
            self::Declined => InterviewStatus::Declined,
            self::RescheduleRequested => InterviewStatus::RescheduleRequested,
        };
    }
}
