<?php

namespace App\Actions\Companies;

use App\Data\Companies\CompanyReviewDetails;
use App\Enums\Companies\CompanyReviewAction;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Companies\CompanyReview;
use InvalidArgumentException;

final readonly class ModerateCompany
{
    public function __construct(private CompanyReview $review) {}

    public function handle(User $actor, Company $company, CompanyReviewAction $decision, ?string $note, ?CompanyReviewDetails $details = null): void
    {
        if ($decision === CompanyReviewAction::Verify) {
            throw new InvalidArgumentException('Use the company verification action for this decision.');
        }

        $this->review->write($actor, $company, $decision, $note, $details);
    }
}
