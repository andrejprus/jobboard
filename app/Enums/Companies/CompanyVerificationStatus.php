<?php

namespace App\Enums\Companies;

enum CompanyVerificationStatus: string
{
    case Unverified = 'unverified';
    case UnderReview = 'under_review';
    case AdditionalInformationRequired = 'additional_information_required';
    case Revoked = 'revoked';
    case Pending = 'pending';
    case DocumentsRequested = 'documents_requested';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public static function fromVerifiedFlag(bool $verified): self
    {
        return $verified ? self::Verified : self::Pending;
    }
}
