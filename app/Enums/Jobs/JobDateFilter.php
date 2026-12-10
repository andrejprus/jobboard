<?php

namespace App\Enums\Jobs;

enum JobDateFilter: int
{
    case Day = 1;
    case Week = 7;
    case Month = 30;
}
