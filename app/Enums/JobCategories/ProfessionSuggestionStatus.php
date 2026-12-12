<?php

namespace App\Enums\JobCategories;

enum ProfessionSuggestionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
