<?php

namespace Tests\Feature\Validation;

use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RequestParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_password_reset_reject_bad_types_with_stable_keys(): void
    {
        $this->postJson('/api/login', ['email' => [], 'password' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->postJson('/api/v1/account/reset-password', ['email' => 'bad', 'token' => [], 'password' => 'short'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'token', 'password']);
    }

    public function test_legacy_job_patch_keeps_omission_separate_from_null(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['title' => 'Original title', 'salary_range' => '100–200']);
        Sanctum::actingAs($owner);

        $this->putJson('/api/jobs/'.$job->id, ['title' => null])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->putJson('/api/jobs/'.$job->id, ['salary_range' => null])->assertOk();
        $this->assertSame('Original title', $job->refresh()->title);
        $this->assertNull($job->salary_range);
    }

    public function test_candidate_invitation_requires_a_valid_job_and_uses_the_owned_vacancy(): void
    {
        $employer = $this->employer();
        $secondEmployer = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create();
        $otherJob = JobListing::factory()->for($secondEmployer->company)->create();
        Sanctum::actingAs($employer);
        $url = '/api/v1/employer/candidates/'.$candidate->id.'/invite';

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('job_id');
        $this->postJson($url, ['job_id' => $otherJob->id])->assertForbidden();
        $this->postJson($url, ['job_id' => $job->id])->assertCreated()->assertJsonPath('data.job_id', $job->id);
        $this->postJson($url, ['job_id' => $job->id])->assertOk();
        $this->assertDatabaseCount(CabinetNotification::class, 1);
    }

    public function test_geography_filters_reject_invalid_bounds_and_legacy_skill_ids_report_index(): void
    {
        $this->getJson('/api/v1/countries?per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        Sanctum::actingAs($this->seeker());
        $this->postJson('/api/profile/skills', ['skills' => [99999999]])->assertUnprocessable()->assertJsonValidationErrors('skills.0');
    }
}
