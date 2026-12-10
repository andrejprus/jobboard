<?php

namespace App\Enums\JobOffers;

enum OfferResponse: string
{
    case Accept = 'accept';
    case Decline = 'decline';

    public function targetStatus(): OfferStatus
    {
        return match ($this) {
            self::Accept => OfferStatus::Accepted,
            self::Decline => OfferStatus::Declined,
        };
    }
}
