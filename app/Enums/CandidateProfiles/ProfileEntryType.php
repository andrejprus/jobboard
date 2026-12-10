<?php

namespace App\Enums\CandidateProfiles;

enum ProfileEntryType: string
{
    case Work = 'work';
    case Education = 'education';
    case Certificate = 'certificate';
    case Language = 'language';
    case Skill = 'skill';
    case Portfolio = 'portfolio';
}
