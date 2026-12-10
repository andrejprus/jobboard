<?php

namespace App\Enums\JobOffers;

enum OfferStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    // Matches the predicate of the unique index for the current offer.
    public const array CURRENT = [self::Draft, self::Pending, self::Approved, self::Sent, self::Accepted];

    public const array CANDIDATE_VISIBLE = [self::Sent, self::Accepted, self::Declined, self::Expired, self::Withdrawn];

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Pending, self::Withdrawn],
            self::Pending => [self::Approved, self::Draft, self::Withdrawn],
            self::Approved => [self::Sent, self::Withdrawn],
            self::Sent => [self::Accepted, self::Declined, self::Expired, self::Withdrawn],
            default => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }
}
