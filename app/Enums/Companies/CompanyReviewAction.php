<?php

namespace App\Enums\Companies;

enum CompanyReviewAction: string
{
    case Review = 'review';
    case Verify = 'verify';
    case Reject = 'reject';
    case RequestDocuments = 'request_documents';
    case Restrict = 'restrict';
    case Restore = 'restore';

    public function changesVerification(): bool
    {
        return $this->verificationStatus() !== null;
    }

    public function verificationStatus(): ?CompanyVerificationStatus
    {
        return match ($this) {
            self::Verify => CompanyVerificationStatus::Verified,
            self::Reject => CompanyVerificationStatus::Rejected,
            self::RequestDocuments => CompanyVerificationStatus::DocumentsRequested,
            self::Restrict, self::Restore, self::Review => null,
        };
    }
}
