<?php

namespace App\Enums\Jobs;

enum JobStatus: string
{
    case Active = 'active';
    case Closed = 'closed';
}
