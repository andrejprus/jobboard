<?php

namespace Database\Seeders\Support;

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobCategories\JobType;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class CompanyRecruitment
{
    private const FEATURED = [
        'Senior Laravel Developer' => '251203', 'Frontend Vue Developer' => '251208',
        'QA Engineer' => '251901', 'DevOps Engineer' => '251207', 'Project Manager' => '251902',
        'IT Recruiter' => '242306', 'Customer Support Specialist' => '422201',
    ];

    private ?Collection $occupations = null;

    /** @var array<int, User> */
    private array $candidates = [];

    public function populate(Company $company, array $sector, City $location, int $index, bool $showcase): void
    {
        if ($index >= 195 || (! $showcase && $index % 13 === 0)) {
            return;
        }

        $titles = $showcase
            ? self::FEATURED
            : array_slice($sector[8], 0, 1 + $index % count($sector[8]));
        if ($this->occupations === null) {
            $sectors = require database_path('data/company-management/sectors.php');
            $codes = array_values(self::FEATURED);
            foreach ($sectors as $definition) {
                array_push($codes, ...array_values($definition[8]));
            }
            $this->occupations = CatalogOccupation::load($codes);
        }
        $jobType = JobType::query()->where('slug', 'full-time')->sole();
        $country = $location->country->code;
        foreach (array_keys($titles) as $slot => $title) {
            $occupation = $this->occupations->get($titles[$title]);
            if (! $occupation) {
                continue;
            }
            $slug = $company->slug.'-'.Str::slug($title);
            $job = $company->jobs()->where('slug', $slug)->first();
            if ($job === null) {
                $factory = JobListing::factory()->for($jobType, 'jobType')->for($company);
                $factory = ! $showcase && $slot === 2 ? $factory->draft() : $factory->published();
                $hybrid = $sector[2] === 'software' && $slot % 3 !== 2;
                $office = $company->offices()->where('is_headquarters', true)->first();
                $job = $factory->create([
                    'slug' => $slug, 'title' => $title, 'category_id' => $occupation->ids['category_id'],
                    'description' => $company->name.' '.$sector[4].".\n\nIn this role you will work with a named mentor, agree measurable priorities and document your decisions. You will review your first project with the team after onboarding.",
                    'location' => $location->name.' · '.$country,
                    'country' => $country, 'city' => $location->name, 'company_office_id' => $office?->id,
                    'salary_range' => null,
                    'created_at' => now()->subDays(32 - $slot),
                    'published_at' => ! $showcase && $slot === 2 ? null : now()->subDays(30 - $slot),
                    'expires_at' => now()->addDays(45),
                ]);

                $job->jobFormDetails()->create([
                    'data' => [
                        ...$occupation->ids,
                        'summary' => $title.' · '.$company->name.' · '.$location->name,
                        'location' => ['country' => $country, 'region_id' => $location->region_id, 'city_id' => $location->id, 'city_name' => $location->name,
                            'latitude' => $location->latitude, 'longitude' => $location->longitude],
                        'work_format' => $hybrid ? 'hybrid' : 'onsite',
                        'salary' => ['min' => 1300 + $slot * 220 + $index % 10 * 50, 'max' => 1600 + $slot * 300 + $index % 10 * 50,
                            'currency' => $country === 'PL' ? 'PLN' : ($country === 'SE' ? 'SEK' : 'EUR'), 'period' => 'monthly', 'tax_type' => 'gross', 'visible' => true],
                        'application' => ['method' => 'internal'],
                    ],
                ]);
            }
            if ($slot === 0) {
                $this->application($company, $job, $index, $showcase, $occupation);
            }
        }
    }

    private function application(Company $company, JobListing $job, int $index, bool $showcase, CatalogOccupation $occupation): void
    {
        $number = $index % 16 + 1;
        $email = "portfolio-candidate-{$number}@jobboard.test";
        if (! isset($this->candidates[$number])) {
            if (InitialAccounts::existing($email)) {
                return;
            }
            $this->candidates[$number] = User::factory()->seeker()->create([
                'email' => $email, 'password' => Hash::make(Str::random(48), ['rounds' => 4]),
            ]);
        }
        $candidate = $this->candidates[$number];
        Profile::query()->firstOrCreate(['user_id' => $candidate->id], ['data' => $occupation->profile()]);
        $resumePath = "resumes/company-candidate-{$number}.pdf";
        $storage = Storage::disk('local');
        if (! $storage->exists($resumePath) && ! $storage->put($resumePath, MediaFiles::pdf(
            $candidate->name, $occupation->name, 'Professional experience · '.$occupation->codes['profession_code']
        ))) {
            throw new RuntimeException('Unable to write a candidate résumé.');
        }

        $status = match (true) {
            $showcase || $index % 7 === 0 => ApplicationStatus::Hired,
            $index % 4 === 0 => ApplicationStatus::Offer,
            $index % 2 === 0 => ApplicationStatus::Interview,
            default => ApplicationStatus::Pending,
        };
        $application = Application::query()->firstOrCreate(['job_id' => $job->id, 'user_id' => $candidate->id], [
            'resume_path' => $resumePath, 'cover_letter' => 'I would like to discuss my experience and the priorities for the '.$job->title.' role.',
            'status' => $status, 'created_at' => now()->subDays(12),
        ]);
        if ($status !== ApplicationStatus::Pending) {
            $interviewAt = $status === ApplicationStatus::Interview ? now()->addDays(4)->startOfHour() : now()->subDays(6)->startOfHour();
            RecruitmentInterview::query()->firstOrCreate(['application_id' => $application->id, 'company_id' => $company->id], [
                'organizer_id' => $company->user_id, 'starts_at' => $interviewAt, 'ends_at' => $interviewAt->copy()->addMinutes(45),
                'timezone' => 'UTC', 'format' => InterviewFormat::Remote, 'title' => 'Introductory interview',
                'proposed_at' => now()->subDays(8),
                'status' => $status === ApplicationStatus::Interview ? InterviewStatus::Invited : InterviewStatus::Completed,
            ]);
        }
        if (in_array($status, [ApplicationStatus::Hired, ApplicationStatus::Offer], true)) {
            $this->offer($company, $application, $job->title, $status);
        }
    }

    private function offer(Company $company, Application $application, string $title, ApplicationStatus $status): void
    {
        $accepted = $status === ApplicationStatus::Hired;
        RecruitmentOffer::unguarded(fn () => RecruitmentOffer::query()->firstOrCreate(
            ['application_id' => $application->id, 'company_id' => $company->id, 'version' => 1],
            ['revision' => 1, 'title' => $title.' · Offer', 'terms' => 'Full-time employment. Start date and onboarding schedule to be agreed with the hiring manager.',
                'status' => $accepted ? OfferStatus::Accepted : OfferStatus::Sent,
                'sent_at' => now()->subDays(3), 'responded_at' => $accepted ? now()->subDay() : null,
                'expires_on' => now()->addDays(12)->toDateString(),
            ],
        ));
    }
}
