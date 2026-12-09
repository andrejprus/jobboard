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
}
