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
    case OnCall = 'on_call';
}
