<?php

namespace Tests\Feature\Database;

use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class RelationalIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_skill_can_only_be_linked_once_to_the_same_user_or_job(): void
    {
        $user = $this->seeker();
        $job = JobListing::factory()->create();
        $skill = Skill::factory()->create();

        $user->skills()->attach($skill);
        $job->skills()->attach($skill);

        $this->assertConstraintRejects(fn () => $user->skills()->attach($skill));
        $this->assertConstraintRejects(fn () => $job->skills()->attach($skill));
        $this->assertCount(1, $user->skills()->get());
        $this->assertCount(1, $job->skills()->get());
    }

    public function test_unique_skill_link_migration_preserves_duplicate_historical_rows_when_it_stops(): void
    {
        $migration = require database_path('migrations/2026_12_24_000500_enforce_unique_skill_links.php');
        $migration->down();

        $user = $this->seeker();
        $skill = Skill::factory()->create();
        $user->skills()->attach($skill);
        $user->skills()->attach($skill);

        try {
            $migration->up();
            $this->fail('The migration accepted duplicate legacy links.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('skill_user', $exception->getMessage());
        }

        $this->assertDatabaseCount('skill_user', 2);
        $this->assertSame(0, (int) DB::scalar("SELECT [unique] FROM pragma_index_list('skill_user') WHERE name = 'skill_user_candidate_skill'"));
    }

    public function test_company_foreign_keys_cannot_point_at_individually_valid_rows_from_different_tenants(): void
    {
        $job = JobListing::factory()->create();
        $application = Application::factory()->for($job, 'job')->create();
        $other = $this->employer()->company;
        $candidate = $application->user;
        $review = ['application_id' => $application->id, 'stage_key' => 'review', 'public_status' => 'reviewed', 'stage_changed_at' => now()];

        $this->assertConstraintRejects(fn () => DB::table('recruitment_cases')->insert([...$review, 'company_id' => $other->id]));
        DB::table('recruitment_cases')->insert([...$review, 'company_id' => $job->company_id]);
        $this->assertConstraintRejects(fn () => DB::table('recruitment_cases')->where('application_id', $application->id)->update(['company_id' => $other->id]));
        $this->assertConstraintRejects(fn () => $job->update(['company_id' => $other->id]));
        $this->assertSame($job->refresh()->company_id, (int) DB::table('recruitment_cases')->where('application_id', $application->id)->value('company_id'));
        $this->assertSame($candidate->id, $application->refresh()->user_id);
    }

    public function test_member_job_assignment_respects_the_company_after_parent_changes(): void
    {
        $job = JobListing::factory()->create();
        $member = CompanyMember::factory()->for($job->company)->create();
        $other = JobListing::factory()->create();

        $this->assertConstraintRejects(fn () => $member->jobs()->attach($other));
        $member->jobs()->attach($job);
        $this->assertConstraintRejects(fn () => $member->update(['company_id' => $other->company_id]));
        $this->assertConstraintRejects(fn () => DB::table('company_member_jobs')->where('job_id', $job->id)->update(['job_id' => $other->id]));

        $this->assertTrue($member->jobs()->sole()->is($job));
    }

    public function test_a_task_can_have_no_job_but_cannot_reference_two_different_jobs(): void
    {
        $job = JobListing::factory()->create();
        $secondJob = JobListing::factory()->for($job->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $task = ['company_id' => $job->company_id, 'title' => 'Review', 'priority' => 'normal', 'status' => 'pending'];

        $unassigned = DB::table('recruitment_tasks')->insertGetId($task);
        $this->assertDatabaseHas('recruitment_tasks', ['id' => $unassigned, 'job_id' => null, 'application_id' => null]);

        $this->assertConstraintRejects(fn () => DB::table('recruitment_tasks')->insert([
            ...$task, 'job_id' => $secondJob->id, 'application_id' => $application->id,
        ]));
        $linked = DB::table('recruitment_tasks')->insertGetId([
            ...$task, 'job_id' => $job->id, 'application_id' => $application->id,
        ]);
        $this->assertConstraintRejects(fn () => $application->update(['job_id' => $secondJob->id]));
        DB::table('recruitment_tasks')->where('id', $linked)->update(['job_id' => null]);

        $this->assertTrue($application->update(['job_id' => $secondJob->id]));
        $this->assertSame($secondJob->id, $application->refresh()->job_id);
    }

    public function test_talent_list_and_scorecard_template_cannot_move_away_from_linked_applications(): void
    {
        $job = JobListing::factory()->create();
        $application = Application::factory()->for($job, 'job')->create();
        $other = $this->employer()->company;
        $list = DB::table('recruitment_talent_lists')->insertGetId(['company_id' => $job->company_id, 'name' => 'Talent']);
        $template = DB::table('recruitment_scorecard_templates')->insertGetId([
            'company_id' => $job->company_id, 'name' => 'Review', 'criteria' => '[]',
        ]);
        DB::table('recruitment_talent_entries')->insert([
            'list_id' => $list, 'application_id' => $application->id,
            'processing_basis' => 'submitted_application', 'retain_until' => now()->addMonth(),
        ]);
        DB::table('recruitment_scorecards')->insert([
            'template_id' => $template, 'application_id' => $application->id, 'ratings' => '[]',
        ]);

        $this->assertConstraintRejects(fn () => DB::table('recruitment_talent_lists')->where('id', $list)->update(['company_id' => $other->id]));
        $this->assertConstraintRejects(fn () => DB::table('recruitment_scorecard_templates')->where('id', $template)->update(['company_id' => $other->id]));
    }

    public function test_migration_reports_existing_mismatches_before_adding_guards(): void
    {
        $migration = require database_path('migrations/2026_12_24_000700_guard_company_relations.php');
        $migration->down();
        $job = JobListing::factory()->create();
        $other = $this->employer()->company;
        $link = ['job_id' => $job->id, 'company_member_id' => CompanyMember::factory()->for($other)->create()->id];
        DB::table('company_member_jobs')->insert($link);

        try {
            $migration->up();
            $this->fail('The migration accepted inconsistent historical data.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('company_member_jobs', $exception->getMessage());
        }

        $this->assertDatabaseHas('company_member_jobs', $link);
        $this->assertSame(0, (int) DB::scalar("SELECT COUNT(*) FROM sqlite_schema WHERE type = 'trigger' AND name GLOB 'guard_company_*'"));
    }

    private function assertConstraintRejects(callable $write): void
    {
        try {
            $write();
            $this->fail('The schema accepted an inconsistent relation.');
        } catch (QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
    }
}
