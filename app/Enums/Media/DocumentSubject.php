<?php

namespace App\Enums\Media;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\Tasks\RecruitmentTask;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

enum DocumentSubject: string
{
    case Job = 'job';
    case Application = 'application';
    case Interview = 'interview';
    case Task = 'task';
    case Scorecard = 'scorecard';
    case Offer = 'offer';
    case TalentEntry = 'talent_entry';
    case Report = 'report';

    public static function forMorph(string $type): ?self
    {
        $model = Relation::getMorphedModel($type) ?? $type;
        foreach (self::cases() as $subject) {
            if ($subject->model() === $model) {
                return $subject;
            }
        }

        return null;
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Job => JobListing::class,
            self::Application => Application::class,
            self::Interview => RecruitmentInterview::class,
            self::Task => RecruitmentTask::class,
            self::Scorecard => RecruitmentScorecard::class,
            self::Offer => RecruitmentOffer::class,
            self::TalentEntry => RecruitmentTalentEntry::class,
            self::Report => Company::class,
        };
    }

    /** @return list<DocumentPurpose> */
    public function purposes(): array
    {
        return match ($this) {
            self::Job => [...DocumentPurpose::PUBLIC_JOB, DocumentPurpose::ScreeningQuestions],
            self::Application => [DocumentPurpose::CoverLetter, DocumentPurpose::ScreeningAnswers],
            self::Interview => [DocumentPurpose::InterviewPrep, DocumentPurpose::InterviewInstructions],
            self::Task => [DocumentPurpose::TaskBrief],
            self::Scorecard => [DocumentPurpose::Scorecard],
            self::Offer => [DocumentPurpose::Offer],
            self::TalentEntry => [DocumentPurpose::TalentNote],
            self::Report => [DocumentPurpose::Report],
        };
    }
}
