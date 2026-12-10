<?php

namespace Tests\Feature\EnumModernization;

use App\Enums\Jobs\JobStatus;
use App\Enums\Moderation\ModerationStatus;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class JobEnumTest extends TestCase
{
    use RefreshDatabase;

    public function test_reading_a_legacy_listing_returns_enums_and_preserves_wire_values(): void
    {
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        DB::table('job_listings')->where('id', $job->id)->update([
            'status' => 'closed', 'moderation_status' => 'hidden',
        ]);
        $job->refresh();

        self::assertSame(JobStatus::Closed, $job->status);
        self::assertSame(ModerationStatus::Hidden, $job->moderation_status);
        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/jobs?view=management&lifecycle=closed')
            ->assertOk()->assertJsonPath('data.0.lifecycle', 'closed')
            ->assertJsonPath('data.0.moderation_status', 'hidden')
            ->assertJsonPath('data.0.priority', 'normal');
    }

    public function test_validated_search_options_keep_integer_query_values_and_reject_unknown_values(): void
    {
        $this->getJson('/api/v1/public/jobs?published_within=7&work_mode=office')->assertOk();
        $this->getJson('/api/v1/public/jobs?published_within=9&sort=irrelevant')
            ->assertUnprocessable()->assertJsonValidationErrors(['published_within', 'sort']);
    }

    public function test_management_orders_priorities_by_rank_and_refuses_unknown_priority(): void
    {
        $employer = $this->employer();
        $normal = JobListing::factory()->for($employer->company)->published()->create();
        $urgent = JobListing::factory()->for($employer->company)->published()->create();
        DB::table('recruitment_job_details')->insert([
            'job_id' => $urgent->id, 'company_id' => $employer->company->id, 'priority' => 'urgent',
        ]);
        Sanctum::actingAs($employer);

        $url = '/api/v1/employer/jobs?view=management&sort=priority';
        $this->getJson($url.'&direction=asc')->assertOk()->assertJsonPath('data.0.id', $normal->id);
        $this->getJson($url.'&direction=desc')->assertOk()->assertJsonPath('data.0.id', $urgent->id);
        $this->getJson($url.'&priority=not_a_priority')->assertUnprocessable()->assertJsonValidationErrors('priority');
    }
}
