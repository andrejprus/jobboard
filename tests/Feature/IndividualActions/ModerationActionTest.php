<?php

namespace Tests\Feature\IndividualActions;

use App\Models\Audit\AuditLog;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ModerationActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_assignment_is_updated_in_parts_and_returned_in_the_queue(): void
    {
        $actor = $this->admin();
        $report = Report::factory()->create();
        $url = '/api/v1/admin/moderation';
        Sanctum::actingAs($actor);

        $this->getJson($url.'/'.$report->id)->assertOk()->assertJsonPath('data.priority', 'normal')
            ->assertJsonPath('data.assignee_id', null);
        $this->patchJson($url.'/'.$report->id, ['assignee_id' => $actor->id])->assertOk()
            ->assertJsonPath('data.assignee_id', $actor->id);
        $this->patchJson($url.'/'.$report->id, ['priority' => 'high'])->assertOk()
            ->assertJsonPath('data.assignee_id', $actor->id)->assertJsonPath('data.priority', 'high');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.priority', 'high')
            ->assertJsonPath('data.0.assignee_id', $actor->id);
        self::assertSame(1, $report->assignment()->count());
    }

    public function test_repeating_job_and_candidate_moderation_does_not_repeat_the_decisions(): void
    {
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($this->employer()->company)->create();
        Sanctum::actingAs($this->admin());

        for ($repeat = 0; $repeat < 2; $repeat++) {
            $this->patchJson("/api/v1/admin/jobs/{$job->id}", ['action' => 'hide', 'note' => 'Verified vacancy report'])->assertOk();
            $this->patchJson("/api/v1/admin/candidates/{$candidate->id}", ['hidden' => true, 'note' => 'Verified profile report'])->assertOk();
            $this->travel(10)->seconds();
        }

        $this->assertSame(1, AuditLog::query()->where('action', 'job.hide')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'candidate.hidden')->count());
    }
}
