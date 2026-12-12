<?php

namespace App\Queries\Media\Recruitment;

use App\Enums\Interviews\InterviewStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\Users\User;
use App\Policies\Applications\ApplicationPolicy;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Rules\Tasks\TaskInput;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Media\Recruitment\DocumentScope;
use App\Services\Recruitment\RecruitmentScope;
use App\Support\Jobs\ApplicationDeadline;
use Illuminate\Database\Eloquent\Builder;

final readonly class DocumentAccess
{
    public function __construct(private ApplicationPolicy $applications, private TalentPoolQuery $talent) {}

    /** @return Builder<JobListing> */
    public static function publishedJobs(): Builder
    {
        $now = now();

        return JobListing::query()->availableForDiscovery()->whereNull('closed_at')->where('published_at', '<=', $now)
            ->whereDoesntHave('jobFormDetails', static fn (Builder $details) => $details
                ->where('application_deadline_micros', '<=', ApplicationDeadline::microseconds($now)));
    }

    public function published(int $owner): DocumentScope
    {
        $job = self::publishedJobs()->findOrFail($owner);

        return new DocumentScope(DocumentSubject::Job, $job, $job->company_id, null, DocumentPurpose::PUBLIC_JOB, jobId: $job->id);
    }

    public function resolve(User $actor, DocumentSubject $subject, int $owner, ?int $companyId, bool $lock = false): DocumentScope
    {
        if ($lock) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
        }
        abort_if($actor->isBlocked(), 403);
        if ($actor->isSeeker()) {
            abort_if($companyId !== null, 403);

            return $this->candidate($actor, $subject, $owner, $lock);
        }

        $company = CompanyAccess::resolve($actor, $companyId);
        abort_unless($company instanceof Company, 403);
        $scope = new RecruitmentScope($company, $actor);

        return match ($subject) {
            DocumentSubject::Job => $this->job($scope, $owner, $lock),
            DocumentSubject::Task => $this->task($scope, $owner, $lock),
            DocumentSubject::TalentEntry => $this->talentEntry($scope, $owner, $lock),
            DocumentSubject::Report => $this->report($scope, $owner, $lock),
            default => $this->hiring($scope, $subject, $owner, $lock),
        };
    }

    private function candidate(User $actor, DocumentSubject $subject, int $owner, bool $lock): DocumentScope
    {
        if ($subject === DocumentSubject::Application) {
            $application = Application::query()->whereBelongsTo($actor, 'user')->with('job')->lock($lock ?: null)->findOrFail($owner);
            abort_unless($this->applications->download($actor, $application), 403);

            return new DocumentScope($subject, $application, $application->job->company_id, $actor->id, $subject->purposes(),
                $application->withdrawn_at === null ? $subject->purposes() : [], application: $application);
        }

        $query = match ($subject) {
            DocumentSubject::Interview => RecruitmentInterview::query()->whereNotIn('status', [InterviewStatus::Declined, InterviewStatus::Cancelled]),
            DocumentSubject::Offer => RecruitmentOffer::query()->whereNotNull('sent_at')->whereIn('status', OfferStatus::CANDIDATE_VISIBLE),
            default => abort(403),
        };
        $record = $query->whereHas('application', static fn (Builder $applications) => $applications
            ->where('user_id', $actor->id)->whereNull('withdrawn_at'))->with('application.job')->lock($lock ?: null)->findOrFail($owner);
        abort_unless($record->company_id === $record->application->job->company_id, 404);

        return new DocumentScope($subject, $record, $record->company_id, $actor->id,
            [$subject === DocumentSubject::Interview ? DocumentPurpose::InterviewInstructions : DocumentPurpose::Offer],
            application: $record->application);
    }

    private function job(RecruitmentScope $scope, int $owner, bool $lock): DocumentScope
    {
        $job = $scope->jobs()->lock($lock ?: null)->findOrFail($owner);
        $writable = CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::JOBS_MANAGE, $job->id);
        $visible = $writable || $scope->can(CompanyAccess::APPLICATIONS_MANAGE)
            ? DocumentSubject::Job->purposes() : DocumentPurpose::PUBLIC_JOB;

        return new DocumentScope(DocumentSubject::Job, $job, $scope->company->id, $scope->actor->id, $visible,
            $writable ? $visible : [], jobId: $job->id);
    }

    private function hiring(RecruitmentScope $scope, DocumentSubject $subject, int $owner, bool $lock): DocumentScope
    {
        $permission = match ($subject) {
            DocumentSubject::Interview => CompanyAccess::INTERVIEWS_MANAGE,
            DocumentSubject::Scorecard => CompanyAccess::SCORECARDS_WRITE,
            DocumentSubject::Offer => CompanyAccess::OFFERS_VIEW,
            default => CompanyAccess::APPLICATIONS_VIEW,
        };
        $applications = $scope->applications($permission)->whereNull('withdrawn_at');

        if ($subject === DocumentSubject::Application) {
            $application = $applications->with('job.company')->lock($lock ?: null)->findOrFail($owner);
            abort_unless($this->applications->download($scope->actor, $application), 403);

            return new DocumentScope($subject, $application, $scope->company->id, $scope->actor->id, $subject->purposes(), application: $application);
        }

        $query = match ($subject) {
            DocumentSubject::Interview => RecruitmentInterview::query()->whereBelongsTo($scope->company),
            DocumentSubject::Offer => RecruitmentOffer::query()->whereBelongsTo($scope->company),
            DocumentSubject::Scorecard => RecruitmentScorecard::query()->whereRelation('template', 'company_id', $scope->company->id)
                ->when(! $scope->can(CompanyAccess::NOTES_VIEW), fn (Builder $q) => $q->where('author_id', $scope->actor->id)),
            default => abort(403),
        };
        $record = $query->whereIn('application_id', $applications->select((new Application)->getQualifiedKeyName()))
            ->with('application')->lock($lock ?: null)->findOrFail($owner);
        $writable = match ($subject) {
            DocumentSubject::Scorecard => $record->author_id === $scope->actor->id,
            DocumentSubject::Offer => CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::OFFERS_MANAGE, $record->application->job_id),
            default => true,
        };

        return new DocumentScope($subject, $record, $scope->company->id, $scope->actor->id, $subject->purposes(),
            $writable ? $subject->purposes() : [], application: $record->application);
    }

    private function task(RecruitmentScope $scope, int $owner, bool $lock): DocumentScope
    {
        $task = TaskInput::query($scope)->lock($lock ?: null)->findOrFail($owner);
        abort_unless(CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::TASKS_MANAGE, $task->job_id), 403);
        $application = $task->application_id === null ? null : $scope->applications(CompanyAccess::TASKS_MANAGE)
            ->where('job_id', $task->job_id)->whereNull('withdrawn_at')->findOrFail($task->application_id);

        return new DocumentScope(DocumentSubject::Task, $task, $scope->company->id, $scope->actor->id,
            [DocumentPurpose::TaskBrief], [DocumentPurpose::TaskBrief], $task->job_id, $application);
    }

    private function talentEntry(RecruitmentScope $scope, int $owner, bool $lock): DocumentScope
    {
        abort_unless($scope->can(CompanyAccess::TALENT_MANAGE), 403);
        $list = RecruitmentTalentEntry::query()->whereRelation('talentList', 'company_id', $scope->company->id)
            ->findOrFail($owner, ['list_id'])->list_id;
        $entry = $this->talent->entries($scope, $list)->with('application')->lock($lock ?: null)->findOrFail($owner);

        return new DocumentScope(DocumentSubject::TalentEntry, $entry, $scope->company->id, $scope->actor->id,
            [DocumentPurpose::TalentNote], [DocumentPurpose::TalentNote], application: $entry->application);
    }

    private function report(RecruitmentScope $scope, int $owner, bool $lock): DocumentScope
    {
        abort_unless($scope->company->id === $owner && CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::ANALYTICS_VIEW), 403);
        $company = Company::query()->lock($lock ?: null)->findOrFail($owner);

        return new DocumentScope(DocumentSubject::Report, $company, $owner, $scope->actor->id, [DocumentPurpose::Report],
            CompanyAccess::isOwner($scope->actor, $company) ? [DocumentPurpose::Report] : []);
    }
}
