<?php

namespace Database\Seeders;

use App\Actions\Media\Recruitment\StoreDocument;
use App\Actions\Recruitment\ManageScorecards;
use App\Actions\TalentPools\AddCandidateToTalentPool;
use App\Actions\TalentPools\CreateTalentList;
use App\Actions\Tasks\ManageRecruitmentTask;
use App\Data\TalentPools\TalentPoolEntry;
use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Media\RecruitmentDocument;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\Recruitment\RecruitmentScorecardTemplate;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Services\Media\Recruitment\DocumentContent;
use App\Services\Media\Recruitment\DocumentFiles;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Database\Seeders\Support\InitialAccounts;
use Database\Seeders\Support\RecruitmentSamples;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

final class RecruitmentDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $jobs = DocumentAccess::publishedJobs()->whereHas('company.user', self::employers(...))
            ->with(RecruitmentSamples::relations())->orderBy('id')->get();
        foreach ($jobs as $job) {
            $this->documents(DocumentSubject::Job, $job, $job);
        }

        $applications = Application::query()->whereNull('withdrawn_at')
            ->whereHas('user', static fn (Builder $users) => $users->candidates()->accountAvailable()->whereIn('email', InitialAccounts::candidates()))
            ->whereHas('job.company.user', self::employers(...))
            ->with(['user', 'job' => static fn ($jobs) => $jobs->with(RecruitmentSamples::relations())])
            ->orderBy('id')->get();
        foreach ($applications as $application) {
            $job = $application->job;
            $this->documents(DocumentSubject::Application, $application, $job, $application->user);
            $interview = RecruitmentInterview::query()->whereBelongsTo($application)->whereBelongsTo($job->company)->orderBy('id')->first();
            if ($interview) {
                $this->documents(DocumentSubject::Interview, $interview, $job);
            }
            $offer = RecruitmentOffer::query()->whereBelongsTo($application)->whereBelongsTo($job->company)->latest('version')->first();
            if ($offer) {
                $this->documents(DocumentSubject::Offer, $offer, $job);
            }
        }

        $example = $applications->first();
        if ($example) {
            $this->supportingRecords($example);
        }

        $companies = collect([$jobs->first()?->company, $example?->job->company])->filter()->unique('id');
        foreach ($companies as $company) {
            $this->reports($company);
        }
    }

    /** @param  Builder<User>  $users */
    private static function employers(Builder $users): void
    {
        $users->employers()->accountAvailable()->whereIn('email', [
            InitialAccounts::credentials('employer')['email'], 'hiring-employer@jobboard.test',
        ]);
    }

    private function supportingRecords(Application $application): void
    {
        $job = $application->job;
        $company = $job->company;
        $scope = new RecruitmentScope($company, $company->user);
        $task = RecruitmentTask::query()->where('company_id', $company->id)->where('application_id', $application->id)
            ->where('job_id', $job->id)->orderBy('id')->first()
            ?? app(ManageRecruitmentTask::class)->create($scope, [
                'title' => 'Review the practical assignment', 'application_id' => $application->id,
                'job_id' => $job->id, 'assigned_to' => $company->user_id,
            ]);
        if ($task) {
            $this->documents(DocumentSubject::Task, $task, $job);
        }

        $name = 'Practical assignment review';
        $cards = app(ManageScorecards::class);
        $template = RecruitmentScorecardTemplate::query()->whereBelongsTo($company)->where('name', $name)->where('category_id', $job->category_id)->first();
        $templateId = $template->id ?? $cards->createTemplate($scope, [
            'name' => $name, 'criteria' => ['Planning', 'Verification'], 'category_id' => $job->category_id,
        ])['id'];
        $query = RecruitmentScorecard::query()->whereBelongsTo($application)->where('template_id', $templateId)->where('author_id', $company->user_id);
        if (! $query->exists() && (! $template || json_decode($template->criteria, true) === ['Planning', 'Verification'])) {
            $cards->save($scope, $application, ['template_id' => $templateId, 'ratings' => [
                ['criterion' => 'Planning', 'score' => 4, 'comment' => 'Clear steps and ownership.'],
                ['criterion' => 'Verification', 'score' => 3, 'comment' => 'Clarify the independent review.'],
            ]]);
        }
        if ($card = $query->first()) {
            $this->documents(DocumentSubject::Scorecard, $card, $job);
        }

        if (! CandidateVisibility::allows($application->user, $company)) {
            return;
        }
        $listName = 'Follow-up interviews';
        $list = RecruitmentTalentList::query()->whereBelongsTo($company)->where('name', $listName)->first()
            ?? app(CreateTalentList::class)->handle($company, $listName, $job->category?->name);
        if ($list) {
            $entry = RecruitmentTalentEntry::query()->where('list_id', $list->id)->whereBelongsTo($application)->first()
                ?? app(AddCandidateToTalentPool::class)->handle($scope, $list->id, $application->id,
                    new TalentPoolEntry(now()->addMonths(3)->toImmutable(), ['Interview'], ['note' => 'Review the sample assignment before the next conversation.']));
            if ($entry && $entry->getAttribute('retain_until')->isFuture()) {
                $this->documents(DocumentSubject::TalentEntry, $entry, $job);
            }
        }
    }

    private function documents(DocumentSubject $subject, Model $owner, JobListing $job, ?User $candidate = null): void
    {
        $actor = $candidate ?? $job->company->user;
        $company = $candidate ? null : $job->company_id;
        foreach ($subject->purposes() as $purpose) {
            $key = implode('.', [$subject->value, $owner->getKey(), $purpose->value]);
            if ($this->complete($key, $actor, $subject, $owner, $company)) {
                continue;
            }
            app(StoreDocument::class)->execute($actor, $subject, $owner->getKey(), $company,
                RecruitmentSamples::document($purpose, $job, $owner, $key));
        }
    }

    private function reports(Company $company): void
    {
        $applications = Application::query()->whereIn('job_id', $company->jobs()->select('id'))
            ->whereNull('withdrawn_at')->select('id');
        $totals = [
            'Job listings' => $company->jobs()->count(),
            'Active applications' => (clone $applications)->count(),
            'Interviews' => RecruitmentInterview::query()->whereBelongsTo($company)->whereIn('application_id', clone $applications)->count(),
            'Offers' => RecruitmentOffer::query()->whereBelongsTo($company)->whereIn('application_id', clone $applications)->count(),
        ];
        foreach (DocumentContent::EXTENSIONS as $mime => $extension) {
            $key = DocumentPurpose::Report->value.'.'.$company->id.'.'.$extension;
            if ($this->complete($key, $company->user, DocumentSubject::Report, $company, $company->id)) {
                continue;
            }
            app(StoreDocument::class)->execute($company->user, DocumentSubject::Report, $company->id, $company->id,
                RecruitmentSamples::report($company, $totals, $mime, $key));
        }
    }

    private function complete(string $key, User $actor, DocumentSubject $subject, Model $owner, ?int $company): bool
    {
        $existing = RecruitmentDocument::withTrashed()->where('sample_key', $key)->first();
        if (! $existing || $existing->trashed()) {
            return $existing !== null;
        }
        $scope = app(DocumentAccess::class)->resolve($actor, $subject, $owner->getKey(), $company);

        return DocumentFiles::valid($scope, $existing);
    }
}
