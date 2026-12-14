<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyVerificationStatus;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\Companies\CompanyReview;
use Illuminate\Support\Facades\DB;

final readonly class DeleteCompanyReview
{
    public function __construct(private AuthorizeBusinessWrite $writes, private AuditLogger $audit) {}

    public function handle(User $actor, Company $company): void
    {
        DB::transaction(function () use ($actor, $company): void {
            $this->writes->handle($actor, 'admin.companies');
            $current = Company::query()->lockForUpdate()->findOrFail($company->id);
            $review = $current->adminReview()->lockForUpdate()->first();
            if (! CompanyReview::hasDecision($current, $review)) {
                return;
            }

            $previous = $review->status ?? CompanyVerificationStatus::fromVerifiedFlag($current->verified_at !== null)->value;
            $restricted = $review->publishing_restricted ?? false;
            if ($review?->publishing_restricted) {
                // Both states share a row. Deleting a review must not restore publication rights.
                $review->update(['status' => CompanyVerificationStatus::Pending->value, 'note' => null, 'updated_by' => $actor->id]);
            } else {
                $review?->delete();
            }
            $current->forceFill(['verified_at' => null, 'verified_by' => null])->save();
            $this->audit->record('company.review_deleted', $current, [
                'before' => ['status' => $previous, 'publishing_restricted' => $restricted],
                'after' => ['status' => CompanyVerificationStatus::Pending->value, 'publishing_restricted' => $restricted],
            ]);
        }, attempts: 3);
    }
}
