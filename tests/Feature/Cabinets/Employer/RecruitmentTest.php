<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_dashboard_counts_only_jobs_and_applications_in_the_selected_company(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'active']);
        Application::factory()->for($job, 'job')->create();
        Application::factory()->for(JobListing::factory()->for($other->company), 'job')->count(2)->create();

        $this->getJson(self::API.'/dashboard')->assertUnauthorized();
        Sanctum::actingAs($this->seeker());
        $this->getJson(self::API.'/dashboard')->assertForbidden();
        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.metrics.active_jobs', 1)
            ->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonPath('data.metrics.new_applications', 1);
        $this->getJson(self::API.'/dashboard?company_id='.$other->company->id)->assertForbidden();
    }

    public function test_company_member_can_work_at_multiple_companies_and_only_on_assigned_jobs(): void
    {
        $first = $this->employer();
        $second = $this->employer();
        $member = $this->employerWithoutCompany();
        $firstJob = JobListing::factory()->for($first->company)->create();
        $unassigned = JobListing::factory()->for($first->company)->create();
        $secondJob = JobListing::factory()->for($second->company)->create();
        $assignedApplication = Application::factory()->for($firstJob, 'job')->create();
        $unassignedApplication = Application::factory()->for($unassigned, 'job')->create();

        Sanctum::actingAs($first);
        $this->postJson(self::API.'/team', [
            'email' => $member->email,
            'role' => 'recruiter',
            'job_ids' => [$secondJob->id],
        ])->assertUnprocessable();
        $firstToken = $this->postJson(self::API.'/team', [
            'email' => $member->email,
            'role' => 'recruiter',
            'job_ids' => [$firstJob->id],
        ])->assertCreated()->json('data.token');
        Sanctum::actingAs($second);
        $secondToken = $this->postJson(self::API.'/team', [
            'email' => $member->email,
            'role' => 'recruiter',
            'job_ids' => [$secondJob->id],
        ])->assertCreated()->json('data.token');

        Sanctum::actingAs($member);
        foreach ([$firstToken, $secondToken] as $token) {
            $this->postJson(self::API.'/team/invitations/accept', ['token' => $token])->assertCreated();
        }
        $this->getJson(self::API.'/companies')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(self::API.'/jobs?company_id='.$first->company->id)->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $firstJob->id);
        $this->getJson(self::API.'/jobs?company_id='.$second->company->id)->assertOk()
            ->assertJsonPath('data.0.id', $secondJob->id);
        $this->getJson(self::API.'/applications/'.$assignedApplication->id)->assertOk();
        $this->getJson(self::API.'/applications/'.$unassignedApplication->id)->assertNotFound();
        $this->postJson(self::API.'/team', ['role' => 'company_administrator'])->assertForbidden();
    }

    public function test_stage_history_is_auditable_and_recruiter_notes_stay_in_the_company(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $seeker = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($seeker)->create();

        Sanctum::actingAs($owner);
        $this->putJson(self::API.'/pipeline/stages', ['stages' => [
            ['key' => 'new', 'name' => 'New', 'public_status' => 'pending'],
            ['key' => 'technical', 'name' => 'Technical screen', 'public_status' => 'interview'],
            ['key' => 'hired', 'name' => 'Hired', 'public_status' => 'hired'],
        ]])->assertOk();
        $this->patchJson(self::API.'/applications/'.$application->id.'/stage', ['stage_key' => 'technical'])
            ->assertOk()->assertJsonPath('data.stage_key', 'technical');
        $this->postJson(self::API.'/applications/'.$application->id.'/notes', ['body' => 'Internal assessment'])
            ->assertCreated();
        $this->assertDatabaseHas('recruitment_stage_transitions', [
            'application_id' => $application->id, 'actor_id' => $owner->id,
            'from_stage' => 'new', 'to_stage' => 'technical', 'public_status' => 'interview',
        ]);
        $this->getJson(self::API.'/applications/'.$application->id)->assertOk()
            ->assertJsonPath('data.notes.0.body', 'Internal assessment')
            ->assertJsonMissingPath('data.resume_path')
            ->assertJsonMissingPath('data.candidate.email');

        Sanctum::actingAs($other);
        $this->getJson(self::API.'/applications/'.$application->id)->assertNotFound();
        Sanctum::actingAs($seeker);
        $this->getJson(self::API.'/applications/'.$application->id)->assertForbidden();
    }

    public function test_interviews_are_private_and_can_be_answered_only_by_the_invited_candidate(): void
    {
        $owner = $this->employer();
        $seeker = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($seeker)->create();

        Sanctum::actingAs($owner);
        $input = [
            'application_id' => $application->id,
            'starts_at' => now()->addDay()->setTimezone('+03:00')->toIso8601String(),
            'ends_at' => now()->addDay()->addHour()->setTimezone('+03:00')->toIso8601String(),
            'format' => 'remote',
            'location' => 'https://meeting.example/one',
        ];
        $id = $this->postJson(self::API.'/interviews', $input)->assertCreated()
            ->assertJsonPath('data.starts_at', Carbon::parse($input['starts_at'])->utc()->toIso8601String())
            ->json('data.id');
        $this->postJson(self::API.'/interviews', $input)->assertUnprocessable();

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/v1/candidate/interviews')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson('/api/v1/candidate/interviews/'.$id, ['status' => 'accepted'])->assertNotFound();
        Sanctum::actingAs($seeker);
        $this->getJson('/api/v1/candidate/interviews')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonMissingPath('data.0.organizer_id');
        $this->patchJson('/api/v1/candidate/interviews/'.$id, ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        Sanctum::actingAs($owner);
        $newStart = now()->addDays(2);
        $this->patchJson(self::API.'/interviews/'.$id, [
            'starts_at' => $newStart->copy()->setTimezone('-05:00')->toIso8601String(),
            'ends_at' => $newStart->copy()->addHour()->setTimezone('-05:00')->toIso8601String(),
            'format' => 'remote',
            'location' => $input['location'],
        ])->assertOk()->assertJsonPath('data.starts_at', $newStart->copy()->utc()->toIso8601String())
            ->assertJsonPath('data.status', 'invited');
    }
}
