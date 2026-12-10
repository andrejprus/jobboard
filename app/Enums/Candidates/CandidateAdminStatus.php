<?php

namespace App\Enums\Candidates;

enum CandidateAdminStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
    case Hidden = 'hidden';
}
