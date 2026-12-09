<?php

namespace App\Data\Applications;

enum ApplicationSubmissionFailure
{
    case Closed;
    case External;
    case Duplicate;
}
