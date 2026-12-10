<?php

namespace App\Enums\Applications;

enum ApplicationStatus: string
{
    case Pending = 'pending';
    case Viewed = 'viewed';
    case Reviewed = 'reviewed';
    case Shortlisted = 'shortlisted';
    case Interview = 'interview';
    case Offer = 'offer';
    case OfferAccepted = 'offer_accepted';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Closed = 'closed';
    case Withdrawn = 'withdrawn';

    public const PIPELINE = [
        self::Pending->value, self::Viewed->value, self::Reviewed->value, self::Shortlisted->value, self::Interview->value, self::Offer->value,
        self::OfferAccepted->value, self::Hired->value, self::Rejected->value, self::Closed->value,
    ];

    public function acceptsClosingReason(): bool
    {
        return $this === self::Closed || $this === self::Rejected;
    }
}
