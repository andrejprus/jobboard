<?php

namespace App\Data\Companies;

use App\Enums\Companies\CompanyVerificationStatus;

final readonly class CompanyReviewDetails
{
    public function __construct(
        public CompanyVerificationStatus $status,
        public bool $publishingRestricted,
    ) {}
}
