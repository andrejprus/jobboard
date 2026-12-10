<?php

namespace App\Enums\Candidates;

enum CandidateSearchMode: string
{
    case Keyword = 'keyword';
    case Boolean = 'boolean';
}
