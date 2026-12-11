<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RejectionReasonCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_selected_code_is_private_and_remains_readable_after_deactivation(): void
    {
        $reasonId = $this->createReason();
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $path = '/api/v1/employer/applications/'.$application->id;

        Sanctum::actingAs($owner);
        $this->patchJson($path.'/stage', ['stage_key' => 'rejected', 'closing_reason_code' => 'role_filled_test', 'closing_reason' => 'Internal note'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseHas(RecruitmentCase::class, ['application_id' => $application->id, 'closing_reason_reference_id' => $reasonId]);
        $this->assertDatabaseHas(RecruitmentStageTransition::class, ['application_id' => $application->id, 'closing_reason_reference_id' => $reasonId]);
        ReferenceEntry::query()->where('id', $reasonId)->update(['active' => false]);

        $this->getJson($path, ['Accept-Language' => 'lt'])->assertOk()->assertJsonPath('data.closing_reason', 'Internal note')
            ->assertJsonPath('data.closing_reason_code', 'role_filled_test')
            ->assertJsonPath('data.closing_reason_name', 'Pareigybė užimta')
            ->assertJsonPath('data.history.0.closing_reason_code', 'role_filled_test')
            ->assertJsonPath('data.history.0.closing_reason_name', 'Pareigybė užimta');
        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonPath('data.0.status', 'rejected')
            ->assertJsonMissingPath('data.0.closing_reason_code')->assertDontSee('Internal note');
    }

    public function test_wrong_catalog_or_inactive_codes_are_rejected_and_legacy_note_only_requests_work(): void
    {
        $reasonId = $this->createReason();
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $path = '/api/v1/employer/applications/'.$application->id.'/stage';

        Sanctum::actingAs($owner);
        $this->patchJson($path, ['stage_key' => 'rejected', 'closing_reason_code' => 'remote'])
            ->assertUnprocessable()->assertJsonValidationErrors(['closing_reason_code']);
        $this->patchJson($path, ['stage_key' => 'review', 'closing_reason_code' => 'role_filled_test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['closing_reason_code']);
        ReferenceEntry::query()->where('id', $reasonId)->update(['active' => false]);
        $this->patchJson($path, ['stage_key' => 'rejected', 'closing_reason_code' => 'role_filled_test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['closing_reason_code']);
        $this->patchJson($path, ['stage_key' => 'rejected', 'closing_reason' => 'Legacy note'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseHas(RecruitmentCase::class, ['application_id' => $application->id, 'closing_reason' => 'Legacy note']);
    }

    private function createReason(): int
    {
        return ReferenceEntry::query()->insertGetId([
            'kind' => 'rejection_reasons', 'code' => 'role_filled_test', 'name' => 'Position filled',
            'labels' => '{"lt":"Pareigybė užimta"}',
        ]);
    }
}
