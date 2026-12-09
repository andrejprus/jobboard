<?php

namespace App\Enums\Interviews;

enum InterviewFormat: string
{
    case Remote = 'remote';
    case Onsite = 'onsite';
    case Phone = 'phone';
}
