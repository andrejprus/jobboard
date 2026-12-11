<?php

namespace Tests\Feature\ApiResources\Leaf113;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentNote;
use App\Models\Jobs\JobListing;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RecruitmentResourcesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_task_write_and_list_use_the_same_explicit_iso_projection(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);

        $this->travelTo(now()->setDate(2025, 6, 10)->setTime(8, 30));
        $due = '2025-06-11T09:30:00+00:00';
        $task = $this->postJson(self::API.'/tasks', [
            'title' => 'Review screening notes',
            'due_at' => $due,
        ])->assertCreated()
            ->assertJsonPath('data.due_at', $due)
            ->assertJsonPath('data.created_at', '2025-06-10T08:30:00+00:00')
            ->json('data');

        $this->getJson(self::API.'/tasks')->assertOk()->assertExactJson([
            'data' => [$task],
            'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 1],
        ]);

        Sanctum::actingAs($this->employer());
        $this->getJson(self::API.'/tasks')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_pipeline_details_and_cards_use_iso_stage_dates_and_scope_internal_notes(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $date = '2025-06-10 08:30:00';

        RecruitmentCase::query()->insert([
            'application_id' => $application->id,
            'company_id' => $owner->company->id,
            'stage_key' => 'review',
            'public_status' => 'reviewed',
            'stage_changed_at' => $date,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
        RecruitmentNote::query()->insert([
            'application_id' => $application->id,
            'author_id' => $owner->id,
            'body' => 'Internal assessment',
            'created_at' => $date,
        ]);

        Sanctum::actingAs($owner);
        $url = self::API.'/applications/'.$application->id;
        $expectedDate = '2025-06-10T08:30:00+00:00';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.stage_changed_at', $expectedDate)
            ->assertJsonPath('data.notes.0.created_at', $expectedDate)
            ->assertJsonPath('data.notes.0.body', 'Internal assessment')
            ->assertJsonPath('data.status', 'reviewed');
        $this->getJson(self::API.'/applications')->assertOk()
            ->assertJsonPath('data.0.stage_changed_at', $expectedDate)
            ->assertJsonMissingPath('data.0.notes');

        Sanctum::actingAs($this->employer());
        $this->getJson($url)->assertNotFound();
        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonMissingPath('data.0.notes');
    }

    public function test_application_resource_serializes_only_already_loaded_relations_without_sql(): void
    {
        $application = Application::factory()->create()->fresh();
        $withRelations = $application->fresh(['user:id,name', 'job:id,title,slug']);
        $request = Request::create(self::API.'/applications');

        DB::enableQueryLog();
        try {
            $unloaded = (new ApplicationEmployerResource($application))->resolve($request);
            $loaded = (new ApplicationEmployerResource($withRelations))->resolve($request);
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        $this->assertNull($unloaded['candidate']);
        $this->assertNull($unloaded['job']);
        $this->assertSame($application->user_id, $loaded['candidate']['id']);
        $this->assertArrayNotHasKey('email', $loaded['candidate']);
        $this->assertArrayNotHasKey('resume_path', $loaded);
    }

    public function test_verification_document_list_contains_only_company_metadata(): void
    {
        $owner = $this->employer();
        $company = $owner->company;
        $document = CompanyVerificationDocument::query()->insertGetId([
            'company_id' => $company->id,
            'uploaded_by' => $owner->id,
            'name' => 'Company registration.pdf',
            'path' => 'company-verification/private.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 256,
            'created_at' => '2025-06-10 08:30:00',
        ]);
        $url = self::API.'/companies/'.$company->id.'/verification-documents';

        Sanctum::actingAs($owner);
        $this->getJson($url)->assertOk()->assertExactJson(['data' => [[
            'id' => $document,
            'name' => 'Company registration.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 256,
            'created_at' => '2025-06-10T08:30:00+00:00',
        ]]]);

        Sanctum::actingAs($this->employer());
        $this->getJson($url)->assertForbidden();
    }
}
