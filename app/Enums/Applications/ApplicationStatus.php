<?php

namespace App\Enums\Applications;

enum ApplicationStatus: string
{
    // The original candidate timeline starts with this transport-only event.
    case Sent = 'sent';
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

    public const array PIPELINE = [
        self::Pending, self::Viewed, self::Reviewed, self::Shortlisted, self::Interview,
        self::Offer, self::OfferAccepted, self::Hired, self::Rejected, self::Closed,
    ];

    public function canWithdraw(): bool
    {
        return match ($this) {
            self::Sent, self::Pending, self::Reviewed, self::Shortlisted, self::Interview, self::Offer => true,
            default => false,
        };
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Hired, self::Rejected, self::Closed, self::Withdrawn => true,
            default => false,
        };
    }

    public function isTimelineEvent(): bool
    {
        return $this === self::Viewed || $this === self::OfferAccepted;
    }

    public function acceptsClosingReason(): bool
    {
        return $this === self::Closed || $this === self::Rejected;
    }
}
