<?php

namespace Tests\Feature\IndividualActions\Leaf113;

use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\RecruitmentActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PipelineActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_replaying_stage_or_assignee_changes_keeps_a_single_history_entry(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($this->seeker())->create(['status' => 'pending']);
        Sanctum::actingAs($owner);

        $url = "/api/v1/employer/applications/{$application->id}";
        $this->patchJson("$url/stage", ['stage_key' => 'review'])->assertOk();
        $this->patchJson("$url/stage", ['stage_key' => 'review'])->assertOk();

        $this->patchJson("$url/assignment", ['assigned_to' => $owner->id])->assertOk();
        $this->patchJson("$url/assignment", ['assigned_to' => $owner->id])->assertOk();

        $this->assertSame(1, RecruitmentStageTransition::query()->where('application_id', $application->id)->count());
        $this->assertSame(1, RecruitmentActivity::query()
            ->where(['action' => 'application.assigned', 'subject_id' => $application->id])->count());
    }
}
