<?php

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Exceptions\ApiProblem;
use App\Models\AtsPipeline\RecruitmentStageDefinition;
use App\Models\Candidates\RecruitmentCandidateList;
use App\Models\Candidates\RecruitmentSavedCandidate;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\Identity\OnboardingProgress;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\Jobs\JobFormDraft;
use App\Models\Media\MediaAttachment;
use App\Models\Media\RecruitmentDocument;
use App\Models\Messaging\Conversation;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Notifications\RecruitmentNotificationRead;
use App\Models\Notifications\ResumeAlert;
use App\Models\Notifications\SavedSearchDelivery;
use App\Models\Recruitment\RecruitmentScorecardTemplate;
use App\Models\Resumes\ResumeGrant;
use App\Models\Seo\SeoRedirect;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

final readonly class DeleteAdminCompany
{
    /** Other company-scoped data must never disappear through cascading deletes. */
    private const DEPENDENTS = [
        CompanyInvitation::class, JobFormDraft::class, Conversation::class, RecruitmentTask::class,
        RecruitmentCandidateList::class, RecruitmentSavedCandidate::class,
        RecruitmentStageDefinition::class, RecruitmentScorecardTemplate::class, RecruitmentTalentList::class,
        ResumeGrant::class, ResumeAlert::class, SavedSearchDelivery::class, ProfessionSuggestion::class,
        RecruitmentActivity::class, RecruitmentNotificationRead::class, CandidateActivityEvent::class,
        CabinetNotification::class, OnboardingProgress::class,
    ];

    public function __construct(private AuthorizeBusinessWrite $writes, private AuditLogger $audit) {}

    public function handle(User $actor, Company $company): void
    {
        DB::transaction(function () use ($actor, $company): void {
            $this->writes->handle($actor, 'admin.companies');
            $current = Company::query()->where('user_id', $company->user_id)->lockForUpdate()->findOrFail($company->id);
            $unused = Company::query()->whereKey($current->id)->whereNull('verified_at')
                ->doesntHave('jobs')->doesntHave('members')->doesntHave('publicProfile')->doesntHave('reports')
                ->doesntHave('adminReview')->doesntHave('verificationDocuments')->doesntHave('documents')
                ->doesntHave('offices')->doesntHave('contacts')->doesntHave('hiringStages')
                ->doesntHave('certifications')->doesntHave('catalogSelections')->doesntHave('departments')
                ->doesntHave('socialLinks')->doesntHave('recruitmentDocuments')
                ->where('company_status', '!=', CompanyStatus::Archived)
                ->whereNotIn('id', RecruitmentDocument::withTrashed()->where('company_id', $current->id)->select('company_id'))
                ->whereNotIn('id', CompanyProfile::query()->where('parent_company_id', $current->id)->select('parent_company_id'));
            foreach (self::DEPENDENTS as $dependent) {
                $unused->whereNotIn('id', $dependent::query()->where('company_id', $current->id)->select('company_id'));
            }
            if (! $unused->exists() || MediaAttachment::query()->whereMorphedTo('attachable', $current)->exists()) {
                throw ApiProblem::translated(409, 'api_errors.conflict', code: 'admin_company_in_use');
            }

            $url = route('web.public.company', ['slug' => $current->slug], absolute: false);
            SeoRedirect::query()->where('target_path', $url)->where('enabled', true)->increment('version', 1, ['enabled' => false]);
            $current->delete();
            $this->audit->record('company.deleted', $current);
        }, attempts: 3);
    }
}
