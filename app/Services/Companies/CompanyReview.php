<?php

namespace App\Services\Companies;

use App\Enums\Companies\CompanyReviewAction;
use App\Models\Companies\Company;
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
            $current = DB::table('company_admin_reviews')->where('company_id', $currentCompany->id)->first();
            $status = $current->status ?? ($currentCompany->verified_at ? 'verified' : 'pending');
            $restricted = (bool) ($current->publishing_restricted ?? false);
            $nextStatus = match ($action) {
                CompanyReviewAction::Verify => 'verified',
                CompanyReviewAction::Reject => 'rejected',
                CompanyReviewAction::RequestDocuments => 'documents_requested',
                default => $status,
            };
            $nextRestriction = match ($action) {
                CompanyReviewAction::Restrict => true,
                CompanyReviewAction::Restore => false,
                default => $restricted,
            };
            $verified = $nextStatus === 'verified';
            $verificationCurrent = $verified === ($currentCompany->verified_at !== null);

            if ($current !== null && $status === $nextStatus && $restricted === $nextRestriction
                && $current->note === $note && (! $action->changesVerification() || $verificationCurrent)) {
                return;
            }

            $now = now();
            DB::table('company_admin_reviews')->upsert([[
                'company_id' => $currentCompany->id, 'status' => $nextStatus, 'publishing_restricted' => $nextRestriction,
                'note' => $note, 'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]], ['company_id'], ['status', 'publishing_restricted', 'note', 'updated_by', 'updated_at']);

            if ($action->changesVerification() && ! $verificationCurrent) {
                $currentCompany->forceFill([
                    'verified_at' => $verified ? $now : null, 'verified_by' => $verified ? $actor->id : null,
                ])->save();
            }

            $this->audit->record("company.{$action->value}", $currentCompany, [
                'before' => ['status' => $status, 'publishing_restricted' => $restricted],
                'after' => ['status' => $nextStatus, 'publishing_restricted' => $nextRestriction],
                'reason' => $note,
            ]);
        }, attempts: 5);
    }
}
