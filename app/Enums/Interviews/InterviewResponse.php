<?php

namespace App\Enums\Interviews;

enum InterviewResponse: string
{
    case Accepted = 'accepted';
    case Declined = 'declined';
    case RescheduleRequested = 'reschedule_requested';
}
