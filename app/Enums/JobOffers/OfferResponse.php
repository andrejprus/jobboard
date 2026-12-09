<?php

namespace App\Enums\JobOffers;

enum OfferResponse: string
{
    case Accept = 'accept';
    case Decline = 'decline';
}
