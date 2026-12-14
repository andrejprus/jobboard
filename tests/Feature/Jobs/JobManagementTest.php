<?php

namespace Tests\Feature\Jobs;

use App\Enums\Interviews\InterviewStatus;
use App\Enums\Jobs\JobLifecycle;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Companies\CompanyAdminReview;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Favorites\CandidateFavorite;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobFormDraft;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Notifications\RecruitmentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class JobManagementTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer/jobs';

    public function test_publication_controls_reflect_company_restrictions_and_preserve_other_actions(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['paused_at' => now()]);
        Sanctum::actingAs($owner);

        $url = self::API.'?view=management&lifecycle=paused';
        self::assertContains('publish', $this->getJson($url)->assertOk()->json('data.0.actions'));
        JobListing::factory()->count(32)->for($owner->company)->create();
        self::assertContains('publish', $this->getJson($url)->assertOk()->json('data.0.actions'));
        CompanyAdminReview::query()->insert([
            'company_id' => $owner->company->id, 'status' => 'restricted', 'publishing_restricted' => true,
        ]);

        $actions = $this->getJson($url)->assertOk()->json('data.0.actions');
        self::assertNotContains('publish', $actions);
        self::assertContains('copy', $actions);
        self::assertContains('close', $actions);
        $this->postJson(self::API.'/'.$job->id.'/actions', ['action' => 'publish'])->assertForbidden();
        $this->postJson(self::API.'/'.$job->id.'/actions', ['action' => 'close'])->assertOk();
        $this->postJson(self::API.'/'.$job->id.'/actions', ['action' => 'close'])->assertOk();
        $this->assertDatabaseCount(RecruitmentActivity::class, 1);
        $this->getJson('/api/v1/employer/dashboard')->assertOk()
            ->assertJsonPath('data.activity.0.action', 'job.close')->assertJsonPath('data.activity.0.job', $job->title);

        $this->postJson(self::API.'/'.$job->id.'/actions', ['action' => 'archive'])->assertOk();
        $archivedActions = $this->getJson(self::API.'/'.$job->id)->assertOk()->json('data.actions');
        self::assertNotContains('edit', $archivedActions);
        self::assertNotContains('assign', $archivedActions);
        self::assertContains('copy', $archivedActions);
    }

    public function test_a_company_can_publish_each_position_and_pause_its_entire_selection(): void
    {
        $owner = $this->employer();
        $jobs = JobListing::factory()->count(31)->for($owner->company)->create(['paused_at' => now()]);
        Sanctum::actingAs($owner);
        foreach ($jobs as $job) {
            $this->postJson(self::API.'/'.$job->id.'/actions', ['action' => 'publish'])->assertOk();
        }
        $this->getJson(self::API.'?view=management&lifecycle=active')->assertOk()->assertJsonPath('meta.total', $jobs->count());
        $this->postJson(self::API.'/bulk-actions', ['job_ids' => $jobs->modelKeys(), 'action' => 'pause'])
            ->assertOk()->assertJsonPath('data.updated_count', $jobs->count());
        $this->getJson(self::API.'?view=management&lifecycle=paused')->assertOk()->assertJsonPath('meta.total', $jobs->count());
    }

    public function test_management_drafts_search_only_personal_new_drafts(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        foreach ([
            [$owner->id, null, 'Platform Operations'],
            [$owner->id, $job->id, 'Platform Editor'],
            [$other->id, null, 'Platform Private'],
            [$owner->id, null, 'Sales'],
        ] as [$actor, $jobId, $title]) {
            JobFormDraft::query()->insert([
                'company_id' => $owner->company->id, 'created_by' => $actor, 'job_id' => $jobId,
                'data' => json_encode(['title' => $title], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Sanctum::actingAs($owner);

        $this->getJson('/api/v1/employer/job-form/drafts?new_only=1&search=platform')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Platform Operations');
        $this->getJson('/api/v1/employer/job-form/drafts?search=platform')
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/employer/job-form/drafts?new_only=maybe')->assertUnprocessable();
    }

    public function test_management_page_filters_sorts_and_reports_scoped_workload(): void
    {
        $owner = $this->employer();
        $foreign = $this->employer();
        $company = $owner->company;
        $role = JobListing::factory()->for($company)->create(['title' => 'Platform engineer', 'views_count' => 17]);
        JobListing::factory()->for($company)->create(['title' => 'Engineering manager']);
        JobListing::factory()->for($foreign->company)->create(['title' => 'Platform engineer private']);
        $department = JobFormDepartment::query()->insertGetId(['company_id' => $company->id, 'name' => 'Platform']);
        JobFormDetails::factory()->for($role, 'job')->create(['data' => ['department_id' => $department]]);
        RecruitmentJobDetail::query()->insert([
            'job_id' => $role->id, 'company_id' => $company->id, 'assigned_to' => $owner->id, 'priority' => 'high', 'openings' => 4,
        ]);
        $application = Application::factory()->for($role, 'job')->create(['status' => 'hired']);
        CandidateFavorite::query()->insert(['job_id' => $role->id, 'user_id' => $application->user_id, 'created_at' => now()]);
        RecruitmentInterview::factory()->for($application)->for($company)->create(['status' => InterviewStatus::Accepted]);
        RecruitmentInterview::factory()->for($application)->for($company)->create(['status' => InterviewStatus::Cancelled]);
        RecruitmentStageTransition::query()->insert([
            'application_id' => $application->id, 'company_id' => $company->id, 'from_stage' => 'interview',
            'to_stage' => 'offer', 'public_status' => 'offer', 'created_at' => now(),
        ]);
        Sanctum::actingAs($owner);

        $this->getJson(self::API.'?view=management&search=platform&priority=high&sort=title&direction=asc&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $role->id)
            ->assertJsonPath('data.0.department.name', 'Platform')->assertJsonPath('data.0.recruiter.id', $owner->id)
            ->assertJsonPath('data.0.openings', 4)->assertJsonPath('data.0.remaining', 3)
            ->assertJsonPath('data.0.views_count', 17)->assertJsonPath('data.0.saves_count', 1)
            ->assertJsonPath('data.0.applications_count', 1)->assertJsonPath('data.0.hired_count', 1)
            ->assertJsonPath('data.0.interviews_count', 1)->assertJsonPath('data.0.offers_count', 1);
        $this->getJson(self::API.'?view=management&sort=unexpected')->assertUnprocessable();
        $this->getJson(self::API.'?view=management&sort=title&direction=asc&per_page=1&page=2')
            ->assertOk()->assertJsonPath('meta.current_page', 2)->assertJsonPath('data.0.id', $role->id);
    }

    public function test_list_aggregates_do_not_add_queries_per_vacancy(): void
    {
        $owner = $this->employer();
        $company = $owner->company;
        $first = JobListing::factory()->for($company)->create();
        Application::factory()->for($first, 'job')->create();
        Sanctum::actingAs($owner);
        $url = self::API.'?view=management&per_page=25';
        $this->getJson($url)->assertOk();

        $queries = function (int $rows) use ($url): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $this->getJson($url)->assertOk()->assertJsonCount($rows, 'data');

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        $baseline = $queries(1);
        foreach (JobListing::factory()->count(10)->for($company)->create() as $job) {
            Application::factory()->for($job, 'job')->create();
        }
        self::assertSame($baseline, $queries(11));
    }

    public function test_management_title_sort_is_case_insensitive_and_updates_on_edit(): void
    {
        $owner = $this->employer();
        $company = $owner->company;
        $alpha = JobListing::factory()->for($company)->create(['title' => 'alpha']);
        $zebra = JobListing::factory()->for($company)->create(['title' => 'Zebra']);
        JobListing::factory()->create(['title' => '000']);
        Sanctum::actingAs($owner);

        $url = self::API.'?view=management&sort=title&direction=asc&per_page=1';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $alpha->id)->assertJsonMissingPath('data.0.title_sort_key');
        $this->getJson($url.'&page=2')->assertOk()->assertJsonPath('data.0.id', $zebra->id);
        $zebra->update(['title' => 'Aardvark']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $zebra->id);
    }

    public function test_bulk_changes_are_atomic_when_a_vacancy_belongs_to_another_company_or_has_changed_state(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $one = JobListing::factory()->for($owner->company)->create(['status' => 'active']);
        $two = JobListing::factory()->for($owner->company)->create(['status' => 'closed', 'closed_at' => now()]);
        $foreign = JobListing::factory()->for($other->company)->create(['status' => 'active']);
        Sanctum::actingAs($owner);

        $this->postJson(self::API.'/bulk-actions', ['job_ids' => [$one->id, $foreign->id], 'action' => 'pause'])->assertNotFound();
        $this->postJson(self::API.'/bulk-actions', ['job_ids' => [$one->id, $two->id], 'action' => 'pause'])->assertUnprocessable();
        self::assertSame(JobLifecycle::Active, $one->refresh()->lifecycleStatus());
        $this->postJson(self::API.'/bulk-actions', ['job_ids' => [$one->id, $two->id], 'action' => 'archive'])
            ->assertOk()->assertJsonPath('data.updated_count', 2);
        self::assertSame(JobLifecycle::Archived, $one->refresh()->lifecycleStatus());
        self::assertSame(JobLifecycle::Active, $foreign->refresh()->lifecycleStatus());
        $this->postJson(self::API.'/'.$one->id.'/actions', ['action' => 'pause'])->assertUnprocessable();
    }

    public function test_partial_recruiter_assignment_preserves_settings_and_viewers_do_not_get_recruitment_metrics(): void
    {
        $owner = $this->employer();
        $company = $owner->company;
        $job = JobListing::factory()->for($company)->create();
        Application::factory()->for($job, 'job')->create();
        $viewer = $this->employerWithoutCompany();
        CompanyMember::factory()->for($company)->for($viewer)->create(['role' => 'viewer'])->jobs()->attach($job);
        RecruitmentJobDetail::query()->insert(['job_id' => $job->id, 'company_id' => $company->id, 'priority' => 'urgent', 'openings' => 3]);
        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/'.$job->id.'/recruitment', ['assigned_to' => $owner->id])->assertOk()
            ->assertJsonPath('data.assigned_to', $owner->id)->assertJsonPath('data.priority', 'urgent')->assertJsonPath('data.openings', 3);
        $foreign = $this->employer();
        $this->patchJson(self::API.'/'.$job->id.'/recruitment', ['assigned_to' => $foreign->id])->assertUnprocessable();

        Sanctum::actingAs($viewer);
        $this->getJson(self::API.'?view=management')->assertOk()->assertJsonPath('data.0.id', $job->id)
            ->assertJsonPath('data.0.applications_count', null)->assertJsonPath('data.0.remaining', null)
            ->assertJsonPath('data.0.actions', ['preview']);
        $this->postJson(self::API.'/bulk-actions', ['job_ids' => [$job->id], 'action' => 'close'])->assertForbidden();
    }
}
