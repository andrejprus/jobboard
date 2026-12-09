<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyReviewAction;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Companies\CompanyReview;

final readonly class VerifyCompany
{
    public function __construct(private CompanyReview $review) {}

    public function handle(User $actor, Company $company, ?string $note): void
    {
        $this->review->write($actor, $company, CompanyReviewAction::Verify, $note);
    }
}
