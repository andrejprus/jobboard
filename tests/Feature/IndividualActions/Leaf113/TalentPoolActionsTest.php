<?php

namespace Tests\Feature\IndividualActions\Leaf113;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\TalentPools\RecruitmentTalentEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $query = RecruitmentTalentEntry::query()->whereKey($id);
        $timestamp = $query->value('updated_at');

        $this->travel(2)->minutes();
        $this->putJson($url, $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->assertDatabaseCount(RecruitmentTalentEntry::class, 1);
        $this->assertTrue($timestamp->equalTo($query->value('updated_at')));

        $this->putJson($url, [...$data, 'note' => 'Available in April'])->assertOk()->assertJsonPath('data.id', $id);
        $this->assertFalse($timestamp->equalTo($query->value('updated_at')));
    }

    public function test_list_orders_visible_candidates_by_name_and_excludes_withdrawals(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $ada = Application::factory()->for($job, 'job')->for($this->seeker(['name' => 'Ada']))->create();
        $zoe = Application::factory()->for($job, 'job')->for($this->seeker(['name' => 'Zoe']))->create();
        Sanctum::actingAs($owner);

        $list = $this->postJson('/api/v1/employer/talent-pool', ['name' => 'Future hires'])->assertCreated()->json('data.id');
        $path = "/api/v1/employer/talent-pool/$list";
        $input = ['tags' => ['qualified'], 'retain_until' => now()->addMonth()->toDateString()];
        $this->putJson($path.'/applications/'.$zoe->id, $input)->assertOk();
        $this->putJson($path.'/applications/'.$ada->id, $input)->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.0.candidate_name', 'Ada')->assertJsonPath('data.1.candidate_name', 'Zoe');

        $ada->forceFill(['withdrawn_at' => now()])->save();
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.candidate_name', 'Zoe');
        Sanctum::actingAs($this->employer());
        $this->getJson($path)->assertNotFound();
    }
}
