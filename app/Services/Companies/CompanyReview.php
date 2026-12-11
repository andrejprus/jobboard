<?php

namespace App\Services\Companies;

use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyAdminReview;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class CompanyReview
{
    public function __construct(private AuditLogger $audit) {}

    public function write(User $actor, Company $company, CompanyReviewAction $action, ?string $note): void
    {
        DB::transaction(function () use ($actor, $company, $action, $note): void {
            Gate::forUser($actor)->authorize('admin.companies');
            $currentCompany = Company::query()->lockForUpdate()->findOrFail($company->id);
            $current = CompanyAdminReview::query()->where('company_id', $currentCompany->id)->first();
            $status = $current === null
                ? CompanyVerificationStatus::fromVerifiedFlag($currentCompany->verified_at !== null)
                : CompanyVerificationStatus::from($current->status);
            $restricted = (bool) ($current->publishing_restricted ?? false);
            $nextStatus = $action->verificationStatus() ?? $status;
            $nextRestriction = match ($action) {
                CompanyReviewAction::Restrict => true,
                CompanyReviewAction::Restore => false,
                default => $restricted,
            };
            $verified = $nextStatus === CompanyVerificationStatus::Verified;
            $verificationCurrent = $verified === ($currentCompany->verified_at !== null);

            if ($current !== null && $status === $nextStatus && $restricted === $nextRestriction
                && $current->note === $note && (! $action->changesVerification() || $verificationCurrent)) {
                return;
            }

            $now = now();
            CompanyAdminReview::query()->upsert([[
                'company_id' => $currentCompany->id, 'status' => $nextStatus->value, 'publishing_restricted' => $nextRestriction,
                'note' => $note, 'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]], ['company_id'], ['status', 'publishing_restricted', 'note', 'updated_by', 'updated_at']);

            if ($action->changesVerification() && ! $verificationCurrent) {
                $currentCompany->forceFill([
                    'verified_at' => $verified ? $now : null, 'verified_by' => $verified ? $actor->id : null,
                ])->save();
            }

            $this->audit->record("company.{$action->value}", $currentCompany, [
                'before' => ['status' => $status->value, 'publishing_restricted' => $restricted],
                'after' => ['status' => $nextStatus->value, 'publishing_restricted' => $nextRestriction],
                'reason' => $note,
            ]);
        }, attempts: 5);
    }
}
