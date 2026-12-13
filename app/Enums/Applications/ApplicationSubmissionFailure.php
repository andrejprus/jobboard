<?php

namespace App\Enums\Applications;

enum ApplicationSubmissionFailure: string
{
    case Closed = 'closed';
    case External = 'external';
    case Duplicate = 'duplicate';
}
