<?php

namespace App\Enums\CandidateProfiles;

enum RemoteWorkPreference: string
{
    case Preferred = 'preferred';
    case Required = 'required';
    case NotPreferred = 'not_preferred';
}
