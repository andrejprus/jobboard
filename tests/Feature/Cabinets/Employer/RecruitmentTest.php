<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_pipeline_shows_withdrawn_applications_and_protects_terminal_states(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $rejected = Application::factory()->for($job, 'job')->create(['status' => 'rejected']);
        $withdrawn = Application::factory()->for($job, 'job')->create(['withdrawn_at' => now()]);
        Sanctum::actingAs($owner);

        $columns = collect($this->getJson(self::API.'/pipeline?job_id='.$job->id)->assertOk()->assertJsonPath('meta.total', 2)->json('data'))->keyBy('status_key');
        self::assertSame($rejected->id, $columns['rejected']['applications'][0]['id']);
        self::assertSame([], $columns['rejected']['applications'][0]['allowed_stage_keys']);
        self::assertSame($withdrawn->id, $columns['withdrawn']['applications'][0]['id']);
        self::assertSame([], $columns['withdrawn']['applications'][0]['allowed_stage_keys']);
        foreach ([$withdrawn, $rejected] as $application) {
            $detail = self::API.'/applications/'.$application->id;
            $this->getJson($detail)->assertOk()->assertJsonPath('data.allowed_stage_keys', []);
            $this->patchJson($detail.'/stage', ['stage_key' => 'review'])->assertConflict();
        }
        $this->assertDatabaseCount(RecruitmentStageTransition::class, 0);
    }

    public function test_pipeline_counts_all_matching_pages_and_prefers_an_explicit_case_stage(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $explicit = Application::factory()->for($job, 'job')->create(['status' => 'pending']);
        Application::factory()->for($job, 'job')->count(61)->create(['status' => 'reviewed']);
        Application::factory()->for($job, 'job')->create(['status' => 'viewed']);
        Application::factory()->for($job, 'job')->create(['status' => 'reviewed', 'withdrawn_at' => now()]);
        Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->create(['status' => 'reviewed']);
        Application::factory()->create(['status' => 'reviewed']);
        Sanctum::actingAs($owner);

        $this->putJson(self::API.'/pipeline/stages', ['stages' => [
            ['key' => 'new', 'name' => 'New', 'public_status' => 'pending'],
            ['key' => 'review', 'name' => 'Review', 'public_status' => 'reviewed'],
            ['key' => 'final-review', 'name' => 'Final review', 'public_status' => 'reviewed'],
        ]])->assertOk();
        $this->patchJson(self::API.'/applications/'.$explicit->id.'/stage', ['stage_key' => 'final-review'])->assertOk();

        $path = self::API.'/pipeline?job_id='.$job->id;
        $first = $this->getJson($path)->assertOk()->assertJsonPath('meta.total', 64)->assertJsonPath('meta.last_page', 2);
        $second = $this->getJson($path.'&page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
        $counts = ['new' => 1, 'review' => 61, 'final-review' => 1, 'status:withdrawn' => 1];
        $this->assertSame($counts, array_column($first->json('data'), 'count', 'key'));
        $this->assertSame($counts, array_column($second->json('data'), 'count', 'key'));
    }

    public function test_manual_hiring_requires_offer_acceptance_in_board_and_application_details(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        Sanctum::actingAs($owner);
        $detail = self::API.'/applications/'.$application->id;

        $board = $this->getJson(self::API.'/pipeline?job_id='.$job->id)->assertOk()->json('data.0.applications.0.allowed_stage_keys');
        $this->getJson($detail)->assertOk()->assertJsonPath('data.allowed_stage_keys', $board);
        foreach (['offer-accepted', 'hired'] as $target) {
            self::assertNotContains($target, $board);
            $this->patchJson($detail.'/stage', ['stage_key' => $target])->assertConflict();
        }
        $this->assertDatabaseCount(RecruitmentStageTransition::class, 0);
        foreach (['offer', 'offer-accepted', 'hired'] as $target) {
            $this->patchJson($detail.'/stage', ['stage_key' => $target])->assertOk()->assertJsonPath('data.stage_key', $target);
        }
        $this->getJson($detail)->assertOk()->assertJsonPath('data.allowed_stage_keys', []);
    }

    public function test_application_workspace_shows_visible_profile_and_future_interviews_without_candidate_leaks(): void
    {
        $owner = $this->employer();
        $seeker = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($seeker)->create();
        $skill = Skill::factory()->create();
        $seeker->skills()->attach($skill);
        $seeker->careerEntries()->create(['type' => 'work', 'data' => ['position' => 'Systems engineer', 'company' => 'Test lab', 'phone' => 'private']]);
        Sanctum::actingAs($owner);
        $meeting = $this->postJson(self::API.'/interviews', [
            'application_id' => $application->id, 'starts_at' => now()->addDay()->toIso8601String(),
            'ends_at' => now()->addDay()->addHour()->toIso8601String(), 'format' => 'remote', 'location' => 'https://meeting.example/one',
        ])->assertCreated()->json('data.id');
        $detail = self::API.'/applications/'.$application->id;
        $this->postJson($detail.'/notes', ['body' => 'Internal assessment'])->assertCreated();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.interviews.0.id', $meeting)
            ->assertJsonPath('data.professional_profile.skills.0.id', $skill->id)
            ->assertJsonPath('data.professional_profile.work_history.0.position', 'Systems engineer')
            ->assertJsonMissingPath('data.professional_profile.work_history.0.phone');

        $seeker->settings()->create(['data' => ['field_visibility' => ['work_history' => 'private']]]);
        $this->getJson($detail)->assertOk()->assertJsonPath('data.professional_profile.work_history', []);
        Sanctum::actingAs($seeker);
        $this->getJson('/api/v1/candidate/applications/'.$application->id)->assertOk()->assertDontSee('Internal assessment')
            ->assertJsonMissingPath('data.notes');
    }

    public function test_pipeline_reports_only_allowed_stage_choices_without_per_card_queries(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        RecruitmentOffer::factory()->for($application)->create(['status' => OfferStatus::Sent]);

        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/pipeline?job_id='.$job->id)->assertOk();
        DB::enableQueryLog();
        $response = $this->getJson(self::API.'/pipeline?job_id='.$job->id)->assertOk();
        $single = count(DB::getQueryLog());
        DB::disableQueryLog();
        $response->assertJsonPath('data.0.applications.0.allowed_stage_keys', ['offer']);

        Application::factory()->count(12)->for($job, 'job')->create();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::API.'/pipeline?job_id='.$job->id)->assertOk()->assertJsonPath('meta.total', 13);
        $this->assertSame($single, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->patchJson(self::API.'/applications/'.$application->id.'/stage', ['stage_key' => 'review'])->assertConflict();
        $this->patchJson(self::API.'/applications/'.$application->id.'/stage', ['stage_key' => 'offer'])->assertOk();
    }

    public function test_pipeline_read_only_member_has_no_move_choices_and_sees_only_assigned_jobs(): void
    {
        $owner = $this->employer();
        $viewer = $this->employerWithoutCompany();
        $job = JobListing::factory()->for($owner->company)->create();
        $assigned = Application::factory()->for($job, 'job')->create();
        Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->create();
        $member = CompanyMember::factory()->for($owner->company)->for($viewer)->create(['role' => TeamMemberRole::Interviewer]);
        $member->jobs()->attach($job);

        Sanctum::actingAs($viewer);
        $company = '?company_id='.$owner->company->id;
        $this->getJson(self::API.'/pipeline'.$company)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.can_move_cards', false)
            ->assertJsonPath('data.0.applications.0.id', $assigned->id)
            ->assertJsonPath('data.0.applications.0.allowed_stage_keys', []);
        $this->patchJson(self::API.'/applications/'.$assigned->id.'/stage'.$company, ['stage_key' => 'review'])->assertForbidden();
    }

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
        $this->assertDatabaseHas(RecruitmentStageTransition::class, [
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
