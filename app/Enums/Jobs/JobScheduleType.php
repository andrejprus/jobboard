<?php

namespace App\Enums\Jobs;

use App\Enums\HasValues;

enum JobScheduleType: string
{
    use HasValues;

    case Fixed = 'fixed';
    case Flexible = 'flexible';
    case Shift = 'shift';
    case Rotating = 'rotating';
    case NightShift = 'night_shift';
    case Weekend = 'weekend';
    case CompressedWorkweek = 'compressed_workweek';
    case IndividualSchedule = 'individual_schedule';
    case OnCall = 'on_call';
}
