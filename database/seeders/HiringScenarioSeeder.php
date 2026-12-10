<?php

namespace Database\Seeders;

use App\Actions\Applications\SubmitApplication;
use App\Actions\Interviews\ScheduleInterview;
use App\Actions\JobOffers\CreateRecruitmentOffer;
use App\Actions\Messaging\StartConversation;
use App\Actions\Resumes\UploadResume;
use App\Data\Applications\ApplicationSubmission;
use App\Data\Interviews\InterviewSchedule;
use App\Data\JobOffers\OfferTerms;
use App\Data\Messaging\OutgoingMessage;
use App\Data\Resumes\ResumeDocumentData;
use App\Data\Resumes\ResumeUploadData;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Resumes\ResumeVisibility;
use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Jobs\JobListing;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

final class HiringScenarioSeeder extends Seeder
{
    public function run(
        UploadResume $uploadResume,
        SubmitApplication $submit,
        ScheduleInterview $schedule,
        CreateRecruitmentOffer $createOffer,
        StartConversation $startConversation,
    ): void {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function () use ($uploadResume, $submit, $schedule, $createOffer, $startConversation): void {
            $employer = User::factory()->employer()->create();
            $candidate = User::factory()->seeker()->create();
            UserSetting::factory()->for($employer)->create(['data' => ['notify_new_applications' => false]]);
            $company = Company::factory()->for($employer)->create();
            CompanyProfile::factory()->for($company)->create();
            $job = JobListing::factory()->for($company)->create(['title' => 'Platform engineer']);

            $skill = Skill::query()->firstOrCreate(['name' => 'JavaScript']);
            $skill->synonyms()->firstOrCreate(['normalized_name' => 'ecmascript'], ['name' => 'ECMAScript']);
            $job->skills()->attach($skill);
            Profile::factory()->for($candidate)->create();
            ProfileEntry::factory()->for($candidate)->skill($skill)->create();
            ProfileEntry::factory()->for($candidate)->create();

            $resume = $uploadResume($candidate, new ResumeUploadData('Engineering resume', 'en', ResumeVisibility::ApplicationsOnly, true),
                ResumeDocumentData::fromValidated(['template' => 'classic', 'content' => ['name' => $candidate->name, 'headline' => 'Platform engineer']]));
            $application = $submit->handle($candidate, (string) $job->id, new ApplicationSubmission(
                resumeVersionId: $resume->versions()->firstOrFail()->id,
                coverLetter: 'I would like to discuss the engineering role.',
            ));
            if (! $application instanceof Application) {
                throw new LogicException('The development hiring application could not be created.');
            }

            $scope = new RecruitmentScope($company, $employer);
            $start = now()->addWeek()->startOfHour()->toImmutable();
            $schedule->handle($scope, $application->id, new InterviewSchedule($start, $start->addHour(), InterviewFormat::Remote));
            $createOffer->handle($scope, $application->id, new OfferTerms('Platform engineer', 'Full-time employment', now()->addWeeks(2)->toDateString()));
            $startConversation->run($employer, $candidate->id, $job->id, $company->id, new OutgoingMessage('Thank you for submitting your application.'));
        });
    }
}
