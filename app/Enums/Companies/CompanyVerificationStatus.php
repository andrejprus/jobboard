<?php

namespace App\Enums\Companies;

enum CompanyVerificationStatus: string
{
    case Pending = 'pending';
    case DocumentsRequested = 'documents_requested';
    case Verified = 'verified';
    case Rejected = 'rejected';

    public static function fromVerifiedFlag(bool $verified): self
    {
        return $verified ? self::Verified : self::Pending;
    }
}
