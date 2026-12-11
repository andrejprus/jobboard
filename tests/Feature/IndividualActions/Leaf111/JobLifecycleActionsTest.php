<?php

namespace Tests\Feature\IndividualActions\Leaf111;

use App\Enums\Jobs\JobStatus;
use App\Models\Audit\AuditLog;
use App\Models\Jobs\JobFormDraft;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class JobLifecycleActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_publication_checks_the_current_job_after_the_authorization_read(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'closed', 'archived_at' => null]);
        $archived = false;
        Event::listen('eloquent.retrieved: '.JobListing::class, function (JobListing $selected) use ($job, &$archived): void {
            if ($selected->is($job) && ! $archived) {
                $archived = true;
                JobListing::query()->where('id', $job->id)->update(['archived_at' => now()]);
            }
        });

        Sanctum::actingAs($owner);
        $this->postJson($this->actions($job), ['action' => 'publish'])->assertUnprocessable();
        $this->assertTrue($archived);
        $this->assertSame(JobStatus::Closed, $job->fresh()->status);
        $this->assertDatabaseMissing(AuditLog::class, ['action' => 'job.lifecycle', 'subject_id' => $job->id]);
    }

    public function test_repeating_the_same_transition_keeps_the_first_timestamps_and_audit(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'active', 'paused_at' => null]);
        Sanctum::actingAs($owner);
        $this->postJson($this->actions($job), ['action' => 'pause'])->assertOk()->assertJsonPath('data.lifecycle', 'paused');
        $paused = $job->fresh();
        $this->travel(2)->minutes();
        $this->postJson($this->actions($job), ['action' => 'pause'])->assertOk()->assertJsonPath('data.lifecycle', 'paused');
        $this->assertEquals($paused->paused_at, $job->fresh()->paused_at);
        $this->assertEquals($paused->updated_at, $job->fresh()->updated_at);
        $this->assertDatabaseCount(AuditLog::class, 1);
    }

    public function test_close_and_archive_keep_the_extended_deadline_and_block_republication(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'active', 'is_draft' => false]);
        $url = $this->actions($job);
        $deadline = now()->addDays(3);
        Sanctum::actingAs($owner);

        $this->postJson($url, ['action' => 'extend', 'expires_at' => $deadline->toIso8601String()])
            ->assertOk()->assertJsonPath('data.expires_at', $deadline->toIso8601String());
        $this->postJson($url, ['action' => 'close'])->assertOk()->assertJsonPath('data.lifecycle', 'closed');
        $this->postJson($url, ['action' => 'archive'])->assertOk()->assertJsonPath('data.lifecycle', 'archived');
        $archivedAt = $job->fresh()->archived_at;
        $this->travel(2)->minutes();
        $this->postJson($url, ['action' => 'archive'])->assertOk()->assertJsonPath('data.lifecycle', 'archived');
        $this->assertEquals($archivedAt, $job->fresh()->archived_at);
        $this->postJson($url, ['action' => 'publish'])->assertUnprocessable();
        $this->postJson($url, ['action' => 'extend', 'expires_at' => now()->addWeek()->toIso8601String()])->assertUnprocessable();
        $this->assertSame($deadline->toIso8601String(), $job->fresh()->expires_at->toIso8601String());
        $this->assertDatabaseCount(AuditLog::class, 3);
    }

    public function test_a_draft_session_key_replays_its_original_record(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $url = '/api/v1/employer/job-form/drafts';
        $payload = ['form' => ['title' => 'Draft vacancy'], 'client_key' => (string) Str::uuid()];
        $first = $this->postJson($url, $payload)->assertCreated()->assertJsonPath('data.reused', false)->json('data.id');
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('data.reused', true)->assertJsonPath('data.id', $first);
        $this->assertDatabaseCount(JobFormDraft::class, 1);
        $this->assertDatabaseCount(AuditLog::class, 1);
    }

    public function test_deletion_requires_the_current_draft_revision_and_audits_the_removed_draft(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $url = '/api/v1/employer/job-form/drafts';
        $draft = $this->postJson($url, ['form' => ['title' => 'Draft vacancy']])->assertCreated()->json('data.id');
        $this->patchJson("$url/$draft", ['form' => ['title' => 'Updated vacancy'], 'revision' => 1])->assertOk();

        $this->deleteJson("$url/$draft", ['revision' => 1])->assertConflict();
        $this->assertDatabaseHas(JobFormDraft::class, ['id' => $draft, 'revision' => 2]);
        $this->deleteJson("$url/$draft", ['revision' => 2])->assertOk()->assertExactJson(['data' => null]);
        $this->assertDatabaseMissing(JobFormDraft::class, ['id' => $draft]);
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'job.draft_deleted']);
    }

    private function actions(JobListing $job): string
    {
        return "/api/v1/employer/jobs/{$job->id}/actions";
    }
}
