<?php

namespace Tests\Feature\Database;

use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\CompanyTeams\CompanyMemberJob;
use App\Models\Jobs\JobListing;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\Recruitment\RecruitmentScorecardTemplate;
use App\Models\Skills\Skill;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Tasks\RecruitmentTask;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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

        $this->assertSame(2, $user->skills()->count());
        $index = collect(Schema::getIndexes($user->skills()->getTable()))
            ->firstWhere('name', 'skill_user_candidate_skill');
        $this->assertFalse($index['unique']);
    }

    public function test_company_foreign_keys_cannot_point_at_individually_valid_rows_from_different_tenants(): void
    {
        $job = JobListing::factory()->create();
        $application = Application::factory()->for($job, 'job')->create();
        $other = $this->employer()->company;
        $candidate = $application->user;
        $review = ['application_id' => $application->id, 'stage_key' => 'review', 'public_status' => 'reviewed', 'stage_changed_at' => now()];

        $this->assertConstraintRejects(fn () => RecruitmentCase::query()->insert([...$review, 'company_id' => $other->id]));
        RecruitmentCase::query()->insert([...$review, 'company_id' => $job->company_id]);
        $this->assertConstraintRejects(fn () => RecruitmentCase::query()->where('application_id', $application->id)->update(['company_id' => $other->id]));
        $this->assertConstraintRejects(fn () => $job->update(['company_id' => $other->id]));
        $this->assertSame($job->refresh()->company_id, (int) RecruitmentCase::query()->where('application_id', $application->id)->first(['company_id'])?->getRawOriginal('company_id'));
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
        $this->assertConstraintRejects(fn () => CompanyMemberJob::query()->where('job_id', $job->id)->update(['job_id' => $other->id]));

        $this->assertTrue($member->jobs()->sole()->is($job));
    }

    public function test_a_task_can_have_no_job_but_cannot_reference_two_different_jobs(): void
    {
        $job = JobListing::factory()->create();
        $secondJob = JobListing::factory()->for($job->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $task = ['company_id' => $job->company_id, 'title' => 'Review', 'priority' => 'normal', 'status' => 'pending'];

        $unassigned = RecruitmentTask::query()->insertGetId($task);
        $this->assertDatabaseHas(RecruitmentTask::class, ['id' => $unassigned, 'job_id' => null, 'application_id' => null]);

        $this->assertConstraintRejects(fn () => RecruitmentTask::query()->insert([
            ...$task, 'job_id' => $secondJob->id, 'application_id' => $application->id,
        ]));
        $linked = RecruitmentTask::query()->insertGetId([
            ...$task, 'job_id' => $job->id, 'application_id' => $application->id,
        ]);
        $this->assertConstraintRejects(fn () => $application->update(['job_id' => $secondJob->id]));
        RecruitmentTask::query()->where('id', $linked)->update(['job_id' => null]);

        $this->assertTrue($application->update(['job_id' => $secondJob->id]));
        $this->assertSame($secondJob->id, $application->refresh()->job_id);
    }

    public function test_talent_list_and_scorecard_template_cannot_move_away_from_linked_applications(): void
    {
        $job = JobListing::factory()->create();
        $application = Application::factory()->for($job, 'job')->create();
        $other = $this->employer()->company;
        $list = RecruitmentTalentList::query()->insertGetId(['company_id' => $job->company_id, 'name' => 'Talent']);
        $template = RecruitmentScorecardTemplate::query()->insertGetId([
            'company_id' => $job->company_id, 'name' => 'Review', 'criteria' => '[]',
        ]);
        RecruitmentTalentEntry::query()->insert([
            'list_id' => $list, 'application_id' => $application->id,
            'processing_basis' => 'submitted_application', 'retain_until' => now()->addMonth(),
        ]);
        RecruitmentScorecard::query()->insert([
            'template_id' => $template, 'application_id' => $application->id, 'ratings' => '[]',
        ]);

        $this->assertConstraintRejects(fn () => RecruitmentTalentList::query()->where('id', $list)->update(['company_id' => $other->id]));
        $this->assertConstraintRejects(fn () => RecruitmentScorecardTemplate::query()->where('id', $template)->update(['company_id' => $other->id]));
    }

    public function test_migration_reports_existing_mismatches_before_adding_guards(): void
    {
        $migration = require database_path('migrations/2026_12_24_000700_guard_company_relations.php');
        $migration->down();
        $job = JobListing::factory()->create();
        $other = $this->employer()->company;
        $link = ['job_id' => $job->id, 'company_member_id' => CompanyMember::factory()->for($other)->create()->id];
        CompanyMemberJob::query()->insert($link);

        try {
            $migration->up();
            $this->fail('The migration accepted inconsistent historical data.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('company_member_jobs', $exception->getMessage());
        }

        $this->assertDatabaseHas(CompanyMemberJob::class, $link);
        $second = ['job_id' => $job->id, 'company_member_id' => CompanyMember::factory()->for($other)->create()->id];
        CompanyMemberJob::query()->insert($second);
        $this->assertDatabaseHas(CompanyMemberJob::class, $second);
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
