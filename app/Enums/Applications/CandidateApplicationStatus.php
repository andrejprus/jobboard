<?php

namespace App\Enums\Applications;

enum CandidateApplicationStatus: string
{
    case Submitted = 'submitted';
    case Reviewing = 'reviewing';
    case Shortlisted = 'shortlisted';
    case Interview = 'interview';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Closed = 'closed';

    public static function forStatus(ApplicationStatus $status): self
    {
        return match ($status) {
            ApplicationStatus::Sent, ApplicationStatus::Pending, ApplicationStatus::Viewed => self::Submitted,
            ApplicationStatus::Reviewed => self::Reviewing,
            ApplicationStatus::Shortlisted => self::Shortlisted,
            ApplicationStatus::Interview => self::Interview,
            ApplicationStatus::Offer, ApplicationStatus::OfferAccepted => self::Offer,
            ApplicationStatus::Hired => self::Hired,
            ApplicationStatus::Rejected => self::Rejected,
            ApplicationStatus::Withdrawn => self::Withdrawn,
            ApplicationStatus::Closed => self::Closed,
        };
    }
}
