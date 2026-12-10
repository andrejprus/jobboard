<?php

namespace App\Enums\CandidateProfiles;

use App\Enums\HasValues;

enum JobSearchStatus: string
{
    use HasValues;

    case ActiveSearch = 'active_search';
    case OpenToOffers = 'open_to_offers';
    case TemporarilyUnavailable = 'temporarily_unavailable';
    case NotInterested = 'not_interested';
}
