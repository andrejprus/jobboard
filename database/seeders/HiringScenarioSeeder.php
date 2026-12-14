<?php

namespace Database\Seeders;

use App\Actions\Applications\SubmitApplication;
use App\Actions\Interviews\ScheduleInterview;
use App\Actions\JobOffers\CreateRecruitmentOffer;
use App\Actions\Messaging\StartConversation;
use App\Actions\Resumes\UploadResume;
use App\Actions\Verification\StoreCompanyVerificationDocument;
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
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\Recruitment\RecruitmentScope;
use Database\Factories\JobCategories\CatalogOccupation;
use Database\Seeders\Support\InitialAccounts;
use Database\Seeders\Support\MediaFiles;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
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
        StoreCompanyVerificationDocument $storeVerification,
    ): void {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function () use ($uploadResume, $submit, $schedule, $createOffer, $startConversation, $storeVerification): void {
            if (InitialAccounts::existing('hiring-employer@jobboard.test') || InitialAccounts::existing('hiring-candidate@jobboard.test')) {
                return;
            }

            $employer = User::factory()->employer()->create(['email' => 'hiring-employer@jobboard.test']);
            $candidate = User::factory()->seeker()->create(['email' => 'hiring-candidate@jobboard.test']);
            UserSetting::factory()->for($employer)->create(['data' => ['notify_new_applications' => false]]);
            $company = Company::factory()->for($employer)->create();
            CompanyProfile::factory()->for($company)->create();
            MediaFiles::upload(MediaFiles::pdf($company->name, 'Company verification exercise',
                'This fictitious example illustrates evidence submission. It does not certify registration, ownership or verification.'),
                'verification-sample.pdf', fn (UploadedFile $file) => $storeVerification->run(
                    $employer, $company, $file->path(), $file->getClientOriginalName(), $file->getMimeType(), $file->getSize(),
                ));
            if (! ReferenceEntry::query()->fromLpk()->exists()) {
                $this->call(LpkCatalogSeeder::class);
            }
            $occupation = CatalogOccupation::find('251207');
            $jobType = JobType::query()->where('slug', 'full-time')->first();
            if ($jobType === null) {
                $this->call(SystemReferencesSeeder::class);
                $jobType = JobType::query()->where('slug', 'full-time')->sole();
            }
            $job = JobListing::factory()->for($company)->forOccupation($occupation)->create([
                'title' => 'Platform engineer',
                'job_type_id' => $jobType->id,
            ]);

            $skill = Skill::query()->firstOrCreate(['name' => 'JavaScript']);
            $skill->synonyms()->firstOrCreate(['normalized_name' => 'ecmascript'], ['name' => 'ECMAScript']);
            $job->skills()->attach($skill);
            $candidate->skills()->attach($skill);
            Profile::factory()->for($candidate)->forOccupation($occupation)->create();
            ProfileEntry::factory()->for($candidate)->skill($skill)->create();
            ProfileEntry::factory()->for($candidate)->forOccupation($occupation)->create();

            $resume = MediaFiles::upload(MediaFiles::pdf($candidate->name, 'Platform engineer',
                'Sample experience with document access, file delivery and automated acceptance tests.'), 'engineering-resume.pdf',
                fn (UploadedFile $file) => $uploadResume($candidate, new ResumeUploadData('Engineering resume', 'en', ResumeVisibility::ApplicationsOnly, true),
                    ResumeDocumentData::fromValidated(['file' => $file, ...$occupation->codes])));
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
            MediaFiles::upload(MediaFiles::pdf('Interview preparation', 'Platform engineer',
                'Technical assignment. Outline a versioned document workflow and describe how you would verify tenant isolation.'),
                'interview-brief.pdf', function (UploadedFile $brief) use ($startConversation, $employer, $candidate, $job, $company): void {
                    MediaFiles::upload(MediaFiles::xlsx(), 'review-rubric.xlsx',
                        function (UploadedFile $rubric) use ($startConversation, $employer, $candidate, $job, $company, $brief): void {
                            $workspace = MediaFiles::image('software');
                            $uploads = array_map(fn (UploadedFile $file): array => [
                                'path' => $file->getPathname(), 'name' => $file->getClientOriginalName(),
                                'extension' => $file->getClientOriginalExtension(), 'size_bytes' => $file->getSize(),
                            ], [$brief, $rubric, $workspace]);
                            $startConversation->run($employer, $candidate->id, $job->id, $company->id,
                                new OutgoingMessage('Here is the technical assignment, review rubric and synthetic illustration of the workspace.', $uploads));
                        });
                });
        });
        $this->call([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);
    }
}
