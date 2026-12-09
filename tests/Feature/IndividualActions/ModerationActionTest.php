<?php

namespace Tests\Feature\IndividualActions;

use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ModerationActionTest extends TestCase
{
    use RefreshDatabase;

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

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'job.hide')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'candidate.hidden')->count());
    }
}
