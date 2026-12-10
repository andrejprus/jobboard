<?php

namespace App\Enums\Identity;

enum OnboardingOperation: string
{
    case Visit = 'visit';
    case Skip = 'skip';
    case Review = 'review';
    case Finish = 'finish';
}
