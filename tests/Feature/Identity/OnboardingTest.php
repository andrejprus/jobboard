<?php

namespace Tests\Feature\Identity;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Identity\OnboardingProgress;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Skills\Skill;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private const CANDIDATE = '/api/v1/candidate/onboarding';

    private const EMPLOYER = '/api/v1/employer/onboarding';

    public function test_candidate_resumes_server_progress_and_reads_existing_editors(): void
    {
        $user = $this->seeker(['first_name' => 'Aistė', 'last_name' => 'Jonaitė', 'country_code' => 'LT']);
        $user->careerProfile()->create(['data' => ['profession' => 'Engineer', 'job_preferences' => [
            'desired_job_title' => 'Platform engineer', 'expected_salary_min' => '1000.00', 'expected_salary_currency' => 'EUR',
        ]]]);
        $user->skills()->attach(Skill::factory()->create());
        $resume = Resume::factory()->for($user, 'owner')->create();
        ResumeVersion::factory()->for($resume)->create();

        $this->actingAs($user)->getJson(self::CANDIDATE)->assertOk()
            ->assertJsonPath('data.current_step', 'privacy')->assertJsonPath('data.version', 0)
            ->assertJsonPath('data.steps.0.status', 'done')->assertJsonPath('data.steps.6.status', 'done')
            ->assertJsonPath('data.steps.7.status', 'pending');
        $this->assertDatabaseCount(OnboardingProgress::class, 0);
        $this->patchJson(self::CANDIDATE, ['operation' => 'finish', 'version' => 0])->assertUnprocessable();
        $this->patchJson(self::CANDIDATE, ['operation' => 'review', 'step' => 'privacy', 'version' => 0])
            ->assertOk()->assertJsonPath('data.steps.7.status', 'done')->assertJsonPath('data.can_finish', true);
        $this->patchJson(self::CANDIDATE, ['operation' => 'finish', 'version' => 1])->assertOk()
            ->assertJsonPath('data.version', 2)->assertJsonStructure(['data' => ['finished_at']]);
        $this->getJson(self::CANDIDATE)->assertOk()->assertJsonPath('data.version', 2);
        $this->assertDatabaseHas(OnboardingProgress::class, ['user_id' => $user->id, 'workspace' => 'candidate', 'version' => 2]);

        $other = $this->seeker(['first_name' => 'Jonas', 'last_name' => 'Kairys']);
        $this->actingAs($other)->getJson(self::CANDIDATE)->assertOk()
            ->assertJsonPath('data.version', 0)->assertJsonPath('data.finished_at', null);
    }

    public function test_candidate_step_mutations_are_bounded_and_stale_tabs_do_not_overwrite(): void
    {
        $candidate = $this->seeker();
        $this->getJson(self::CANDIDATE)->assertUnauthorized();
        $this->actingAs($candidate)->getJson(self::EMPLOYER)->assertForbidden();
        $this->patchJson(self::CANDIDATE, ['operation' => 'visit', 'step' => 'company', 'version' => 0])->assertUnprocessable();
        $this->patchJson(self::CANDIDATE, ['operation' => 'skip', 'step' => 'identity', 'version' => 0])->assertUnprocessable();
        $this->patchJson(self::CANDIDATE, ['operation' => 'visit', 'version' => 0])->assertUnprocessable()->assertJsonValidationErrors('step');
        $this->patchJson(self::CANDIDATE, ['operation' => 'visit', 'step' => 'skills', 'version' => 0, 'company_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->assertDatabaseCount(OnboardingProgress::class, 0);

        $this->patchJson(self::CANDIDATE, ['operation' => 'visit', 'step' => 'skills', 'version' => 0])
            ->assertOk()->assertJsonPath('data.current_step', 'skills')->assertJsonPath('data.version', 1);
        $this->patchJson(self::CANDIDATE, ['operation' => 'skip', 'step' => 'profession', 'version' => 0])->assertConflict();
        $this->patchJson(self::CANDIDATE, ['operation' => 'skip', 'step' => 'profession', 'version' => 1])
            ->assertOk()->assertJsonPath('data.steps.1.status', 'skipped')->assertJsonPath('data.version', 2);
        $candidate->careerProfile()->create(['data' => ['profession' => 'Designer']]);
        $this->getJson(self::CANDIDATE)->assertOk()->assertJsonPath('data.steps.1.status', 'done')->assertJsonPath('data.version', 2);
    }

    public function test_company_progress_is_separate_and_does_not_grant_verification_or_read_another_company(): void
    {
        $owner = $this->employer();
        $company = $owner->company;
        $second = Company::factory()->for($owner)->create();
        $foreign = $this->employer()->company;
        $reviewer = $this->employerWithoutCompany();
        CompanyMember::factory()->for($company)->for($reviewer)->create(['role' => TeamMemberRole::Recruiter]);

        $company->publicProfile()->create(['country_code' => 'LT', 'legal_name' => 'Example incorporated']);
        CompanyVerificationDocument::query()->insert([
            'company_id' => $company->id, 'name' => 'fixture.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
            'path' => 'private-fixture.pdf', 'created_at' => now(),
        ]);
        JobListing::factory()->draft()->for($company)->create();

        $this->actingAs($owner)->getJson(self::EMPLOYER.'?company_id='.$company->id)->assertOk()
            ->assertJsonPath('data.steps.1.status', 'done')->assertJsonPath('data.steps.8.status', 'submitted')
            ->assertJsonPath('data.steps.9.status', 'done');
        $this->assertNull($company->refresh()->verified_at);
        $this->patchJson(self::EMPLOYER.'?company_id='.$company->id, ['operation' => 'visit', 'step' => 'description', 'version' => 0])
            ->assertOk()->assertJsonPath('data.current_step', 'description');
        $this->getJson(self::EMPLOYER.'?company_id='.$second->id)->assertOk()
            ->assertJsonPath('data.version', 0)->assertJsonPath('data.steps.8.status', 'pending');
        $this->getJson(self::EMPLOYER.'?company_id='.$foreign->id)->assertForbidden();
        $this->patchJson(self::EMPLOYER.'?company_id='.$foreign->id, ['operation' => 'skip', 'step' => 'legal', 'version' => 0])->assertForbidden();
        $this->actingAs($reviewer)->getJson(self::EMPLOYER.'?company_id='.$company->id)->assertForbidden();
        $this->assertDatabaseCount(OnboardingProgress::class, 1);
    }
}
