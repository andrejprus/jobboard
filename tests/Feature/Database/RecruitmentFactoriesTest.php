<?php

namespace Tests\Feature\Database;

use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RecruitmentFactoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_profile_factory_reuses_the_selected_company(): void
    {
        $company = Company::factory()->create();
        $this->assertTrue(method_exists(CompanyProfile::class, 'factory'));

        $profile = CompanyProfile::factory()->for($company)->create();

        $this->assertTrue($profile->company->is($company));
        $this->assertTrue($company->publicProfile->is($profile));
    }

    public function test_company_member_factory_creates_an_active_employer_in_the_selected_company(): void
    {
        $company = Company::factory()->create();
        $this->assertTrue(method_exists(CompanyMember::class, 'factory'));

        $member = CompanyMember::factory()->for($company)->create();

        $this->assertTrue($member->company->is($company));
        $this->assertTrue($member->user->isEmployer());
        $this->assertFalse($member->user->is($company->user));
        $this->assertTrue($member->active);
    }

    public function test_job_details_factory_persists_a_salary_without_exposing_a_hidden_amount(): void
    {
        $job = JobListing::factory()->create(['salary_range' => null]);
        $this->assertTrue(method_exists(JobFormDetails::class, 'factory'));

        $details = JobFormDetails::factory()->for($job, 'job')->create([
            'data' => ['salary' => ['min' => '3100.25', 'currency' => 'EUR', 'visible' => false]],
        ])->refresh();

        $this->assertTrue($details->job->is($job));
        $this->assertTrue($job->jobFormDetails->is($details));
        $this->assertSame(310025, $details->getAttribute('salary_min_minor'));
        $this->assertNull($details->publicProjection()['salary']);
    }

    public function test_interview_factory_derives_the_company_and_organizer_from_the_application(): void
    {
        $application = Application::factory()->create();
        $this->assertTrue(method_exists(RecruitmentInterview::class, 'factory'));

        $interview = RecruitmentInterview::factory()->for($application)->create();

        $this->assertTrue($interview->application->is($application));
        $this->assertTrue($interview->company->is($application->job->company));
        $this->assertTrue($interview->organizer->is($application->job->company->user));
        $this->assertTrue($interview->ends_at->isAfter($interview->starts_at));
    }

    public function test_offer_factory_uses_the_applications_company_and_preserves_one_active_offer(): void
    {
        $application = Application::factory()->create();
        $this->assertTrue(method_exists(RecruitmentOffer::class, 'factory'));

        $offer = RecruitmentOffer::factory()->for($application)->create();

        $this->assertTrue($offer->application->is($application));
        $this->assertTrue($offer->company->is($application->job->company));
        $this->assertSame(OfferStatus::Draft, $offer->displayStatus());

        $this->expectException(UniqueConstraintViolationException::class);

        RecruitmentOffer::factory()->for($application)->create(['version' => 2]);
    }
}
