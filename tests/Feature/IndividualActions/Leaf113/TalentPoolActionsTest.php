<?php

namespace Tests\Feature\IndividualActions\Leaf113;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class TalentPoolActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeating_the_same_entry_preserves_its_identity_and_timestamp(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($this->seeker())->create();
        Sanctum::actingAs($owner);

        $list = $this->postJson('/api/v1/employer/talent-pool', ['name' => 'Future hires'])->assertCreated()->json('data.id');
        $url = "/api/v1/employer/talent-pool/$list/applications/{$application->id}";
        $data = ['tags' => ['qualified'], 'retain_until' => now()->addMonth()->toDateString()];

        $id = $this->putJson($url, $data)->assertOk()->json('data.id');
        $query = DB::table('recruitment_talent_entries')->where('id', $id);
        $timestamp = $query->value('updated_at');

        $this->travel(2)->minutes();
        $this->putJson($url, $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount('recruitment_talent_entries', 1);
        $this->assertSame($timestamp, $query->value('updated_at'));

        $this->putJson($url, [...$data, 'note' => 'Available in April'])->assertOk()->assertJsonPath('data.id', $id);
        $this->assertNotSame($timestamp, $query->value('updated_at'));
    }
}
