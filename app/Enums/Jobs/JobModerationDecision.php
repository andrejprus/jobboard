<?php

namespace App\Enums\Jobs;

enum JobModerationDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case RequestCorrections = 'request_corrections';
    case Hide = 'hide';
    case Archive = 'archive';
}
