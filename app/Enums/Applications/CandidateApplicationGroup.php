<?php

namespace App\Enums\Applications;

enum CandidateApplicationGroup: string
{
    case Active = 'active';
    case InReview = 'in_review';

    /** @return list<string> */
    public function statuses(): array
    {
        $inReview = [ApplicationStatus::Viewed->value, ApplicationStatus::Reviewed->value, ApplicationStatus::Shortlisted->value];

        return match ($this) {
            self::Active => [
                ...$inReview, ApplicationStatus::Sent->value, ApplicationStatus::Pending->value,
                ApplicationStatus::Interview->value, ApplicationStatus::Offer->value, ApplicationStatus::OfferAccepted->value,
            ],
            self::InReview => $inReview,
        };
    }
}
