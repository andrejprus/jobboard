<?php

namespace App\Queries\Media\Recruitment;

use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Media\RecruitmentDocument;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\Tasks\RecruitmentTask;
use App\Services\Media\Recruitment\DocumentFiles;
use App\Services\Media\Recruitment\DocumentScope;
use Illuminate\Database\Eloquent\Relations\MorphTo;

final class DocumentIntegrity
{
    /** @return iterable<array{RecruitmentDocument, ?DocumentScope}> */
    public function entries(): iterable
    {
        // Never instantiate an unrecognised polymorphic type from a damaged record.
        $types = array_map(static function (DocumentSubject $subject): string {
            $class = $subject->model();

            return (new $class)->getMorphClass();
        }, DocumentSubject::cases());
        foreach (RecruitmentDocument::query()->whereNotIn('subject_type', $types)->lazyById(100) as $document) {
            yield [$document, null];
        }

        $query = RecruitmentDocument::query()->whereIn('subject_type', $types)
            ->with(['subject' => static fn (MorphTo $subject) => $subject->morphWith([
                Application::class => ['job:id,company_id'],
                RecruitmentInterview::class => ['application.job:id,company_id'],
                RecruitmentOffer::class => ['application.job:id,company_id'],
                RecruitmentScorecard::class => ['application.job:id,company_id', 'template:id,company_id'],
                RecruitmentTalentEntry::class => ['application.job:id,company_id', 'talentList:id,company_id'],
                RecruitmentTask::class => ['application.job:id,company_id', 'job:id,company_id'],
            ])]);
        foreach ($query->lazyById(100) as $document) {
            yield [$document, $this->scope($document)];
        }
    }

    private function scope(RecruitmentDocument $document): ?DocumentScope
    {
        $subject = DocumentSubject::forMorph($document->subject_type);
        $owner = $document->subject;
        $purpose = DocumentPurpose::tryFrom($document->getRawOriginal('purpose'));
        if (! $subject || ! $owner || ! in_array($purpose, $subject->purposes(), true)) {
            return null;
        }
        $application = match (true) {
            $owner instanceof Application => $owner,
            $owner instanceof JobListing, $owner instanceof Company => null,
            default => $owner->getRelation('application'),
        };
        $companyId = match (true) {
            $owner instanceof Company => $owner->id,
            $owner instanceof Application => $owner->job?->company_id,
            $owner instanceof RecruitmentScorecard => $owner->template?->company_id,
            $owner instanceof RecruitmentTalentEntry => $owner->talentList?->company_id,
            default => $owner->getAttribute('company_id'),
        };
        $jobId = match (true) {
            $owner instanceof JobListing => $owner->id,
            $owner instanceof RecruitmentTask => $owner->job_id,
            default => null,
        };
        if (! $companyId || ($application && $application->job?->company_id !== $companyId)
            || ($owner->getAttribute('application_id') !== null && ! $application)
            || ($owner instanceof RecruitmentTask && (
                ($jobId !== null && $owner->job?->company_id !== $companyId)
                || ($application && $application->job_id !== $jobId)
            ))) {
            return null;
        }

        $scope = new DocumentScope($subject, $owner, $companyId, null, $subject->purposes(),
            jobId: $jobId, application: $application);
        foreach ($scope->binding() as $key => $value) {
            if ($document->getAttribute($key) !== $value) {
                return null;
            }
        }

        return DocumentFiles::belongsTo($scope, $document) ? $scope : null;
    }
}
