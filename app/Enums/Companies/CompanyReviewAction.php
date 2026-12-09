<?php

namespace App\Enums\Companies;

enum CompanyReviewAction: string
{
    case Verify = 'verify';
    case Reject = 'reject';
    case RequestDocuments = 'request_documents';
    case Restrict = 'restrict';
    case Restore = 'restore';

    public function changesVerification(): bool
    {
        return match ($this) {
            self::Verify, self::Reject, self::RequestDocuments => true,
            self::Restrict, self::Restore => false,
        };
    }
}
