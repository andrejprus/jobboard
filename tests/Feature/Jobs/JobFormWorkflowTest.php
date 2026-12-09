<?php

namespace Tests\Feature\Jobs;

use App\Models\JobCategories\Category;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\JobCategories\JobType;
use App\Models\Settings\PlatformSetting;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobFormWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer/job-form';

    public function test_incomplete_draft_is_private_and_requires_the_latest_revision_to_publish(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);
        $draft = $this->postJson(self::API.'/drafts', ['form' => ['title' => 'Platform engineer']])
            ->assertCreated()->assertJsonPath('data.revision', 1)->json('data.id');
        $url = self::API.'/drafts/'.$draft;
        $this->getJson(self::API.'/drafts')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('job_listings', 0);
        $this->postJson($url.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors(['form.description', 'form.category_id', 'form.job_type_id']);
        $this->patchJson($url, ['revision' => 1, 'form' => $this->complete()])->assertOk()->assertJsonPath('data.revision', 2);
        $this->patchJson($url, ['revision' => 1, 'form' => ['title' => 'Outdated tab']])->assertConflict();
        $this->postJson($url.'/publish', ['revision' => 1])->assertConflict();

        Sanctum::actingAs($other);
        $this->getJson($url)->assertNotFound();
        $this->patchJson($url, ['revision' => 2, 'form' => ['title' => 'Other tenant']])->assertNotFound();

        Sanctum::actingAs($owner);
        $job = $this->postJson($url.'/publish', ['revision' => 2])->assertOk()
            ->assertJsonPath('data.status', 'published')->json('data.published_job.id');
        $this->postJson($url.'/publish', ['revision' => 2])->assertOk()->assertJsonPath('data.published_job.id', $job);
        $this->assertDatabaseCount('job_listings', 1);
        $this->assertDatabaseHas('job_listings', ['id' => $job, 'company_id' => $owner->company->id, 'status' => 'active']);
        $this->assertDatabaseHas('recruitment_job_details', ['job_id' => $job, 'priority' => 'high', 'openings' => 3]);
    }

    public function test_public_projection_hides_salary_amount_and_private_contact_fields(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $data = $this->complete();
        $data['salary'] = ['min' => '3500.25', 'max' => '4900.75', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross', 'visible' => false];
        $data['contact'] = ['visibility' => 'internal', 'email' => 'private-hr@example.test'];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $data])->assertCreated()->json('data.id');
        $jobId = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job.id');
        $job = JobListing::findOrFail($jobId);
        $this->assertNull($job->salary_range);
        $this->assertNull($job->currency);
        $projection = JobFormDetails::publicFor($job);
        $this->assertNull($projection['salary']);
        $this->assertNull($projection['contact']);
        $this->assertArrayNotHasKey('recruiter_id', $projection);
        $this->assertSame('3500.25', JobFormDetails::find($jobId)->data['salary']['min']);
    }

    public function test_cabinet_details_show_formatting_and_public_detail_follows_plain_legacy_updates(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $form = $this->complete();
        $form['description']['content'][0]['content'][0]['marks'] = [['type' => 'bold']];
        $form['hiring_process_document'] = ['type' => 'doc', 'content' => [[
            'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Meet the team', 'marks' => [['type' => 'italic']]]],
        ]]];
        $draft = $this->postJson(self::API.'/drafts', ['form' => $form])->assertCreated()->json('data.id');
        $job = $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertOk()->json('data.published_job');

        $this->getJson('/api/v1/employer/jobs/'.$job['id'])->assertOk()
            ->assertJsonPath('data.form.description', $form['description'])
            ->assertJsonPath('data.form.hiring_process_document', $form['hiring_process_document']);

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/admin/jobs/'.$job['id'])->assertOk()
            ->assertJsonPath('data.description_document', $form['description']);

        Sanctum::actingAs($owner);
        $newDescription = 'New plain description from a legacy client.';
        $this->patchJson('/api/v1/employer/jobs/'.$job['id'], ['description' => $newDescription])->assertOk();
        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
            ->assertJsonPath('data.description', $newDescription)
            ->assertJsonMissingPath('data.form.description')
            ->assertJsonPath('data.form.hiring_process_document', $form['hiring_process_document']);
    }

    public function test_publication_rejects_mismatched_taxonomy_foreign_staff_and_invalid_ranges(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $data = $this->complete();
        $data['recruiter_id'] = $other->id;
        $data['salary'] = ['min' => 500, 'max' => 400, 'currency' => 'EUR', 'period' => 'monthly'];
        $data['experience_min'] = 8;
        $data['experience_max'] = 4;
        $riga = $this->geographicRegion('LV', 'LV-RIX', 'Rīga');
        $data['location'] = ['country' => 'LT', 'city_id' => $this->geographicCity($riga, 'Rīga')->id];
        Sanctum::actingAs($owner);
        $this->postJson(self::API.'/drafts', ['form' => $data])->assertUnprocessable()
            ->assertJsonValidationErrors('form.location.city_id');
        unset($data['location']['city_id']);
        $draft = $this->postJson(self::API.'/drafts', ['form' => $data])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1])->assertUnprocessable()
            ->assertJsonValidationErrors(['form.recruiter_id', 'form.salary.max', 'form.experience_max']);
        $this->assertDatabaseCount('job_listings', 0);
    }

    public function test_edit_keeps_lifecycle_and_duplicate_is_an_unpublished_draft_with_company_cap(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'closed', 'archived_at' => null]);
        Sanctum::actingAs($owner);
        $this->getJson(self::API.'/jobs/'.$job->id)->assertOk()->assertJsonPath('data.form.title', $job->title);
        $original = $this->postJson(self::API.'/drafts', ['job_id' => $job->id, 'form' => $this->complete()])
            ->assertCreated()->json('data.id');
        $this->postJson(self::API.'/drafts/'.$original.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk()
            ->assertJsonPath('data.published_job.id', $job->id);
        $this->assertSame('closed', $job->fresh()->status);

        $duplicate = $this->postJson(self::API.'/jobs/'.$job->id.'/duplicate')->assertCreated()->json('data');
        $this->assertNull($duplicate['job_id']);
        $this->assertDatabaseCount('job_listings', 1);
        DB::table('company_admin_reviews')->insert(['company_id' => $owner->company->id, 'status' => 'restricted', 'publishing_restricted' => true]);
        $this->postJson(self::API.'/drafts/'.$duplicate['id'].'/publish', ['revision' => 1])->assertForbidden();
        DB::table('company_admin_reviews')->delete();
        PlatformSetting::set('max_active_jobs_per_employer', 1);
        JobListing::factory()->for($owner->company)->create(['status' => 'active']);
        $this->postJson(self::API.'/drafts/'.$duplicate['id'].'/publish', ['revision' => 1])->assertUnprocessable();
    }

    public function test_question_snapshots_normalize_typed_answers_and_reject_invalid_values(): void
    {
        $definitions = [
            'Legacy question',
            ['id' => 'remote', 'label' => 'Remote available?', 'type' => 'boolean', 'required' => true],
            ['id' => 'languages', 'label' => 'Working languages', 'type' => 'multiple', 'required' => true, 'choices' => ['English', 'French']],
            ['id' => 'hours', 'label' => 'Weekly availability', 'type' => 'number', 'min' => 1, 'max' => 40],
        ];
        $result = ScreeningQuestions::validateAnswers($definitions, ['remote' => '0', 'languages' => ['French'], 'hours' => '37.5']);
        $this->assertSame(['id' => 0, 'question' => 'Legacy question', 'answer' => null], $result[0]);
        $this->assertSame(false, $result[1]['answer']);
        $this->assertSame(['French'], $result[2]['answer']);
        $this->assertSame(37.5, $result[3]['answer']);
        $this->expectException(ValidationException::class);
        ScreeningQuestions::validateAnswers($definitions, ['remote' => 'maybe', 'languages' => ['Unlisted'], 'hours' => -5]);
    }

    public function test_editor_preserves_legacy_display_fields_and_ignores_public_view_counters(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create([
            'country' => null, 'city' => null, 'location' => 'Warehouse campus', 'salary_range' => 'Negotiated salary',
        ]);
        Sanctum::actingAs($owner);
        $draft = $this->postJson(self::API.'/drafts', ['job_id' => $job->id, 'form' => $this->complete()])
            ->assertCreated()->json('data.id');
        $job->increment('views_count');
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1, 'intent' => 'save'])->assertOk();
        $this->assertSame('Warehouse campus', $job->fresh()->location);
        $this->assertSame('Negotiated salary', $job->fresh()->salary_range);

        $draft = $this->postJson(self::API.'/drafts', ['job_id' => $job->id, 'form' => ['title' => 'Local edit']])
            ->assertCreated()->json('data.id');
        $job->fresh()->update(['title' => 'Changed in another editor']);
        $this->postJson(self::API.'/drafts/'.$draft.'/publish', ['revision' => 1, 'intent' => 'save'])->assertConflict();
        $this->assertSame('Changed in another editor', $job->fresh()->title);
    }

    public function test_unsupported_editor_nodes_and_executable_urls_cannot_be_saved(): void
    {
        Sanctum::actingAs($this->employer());
        $form = $this->complete();
        $form['description']['content'][0]['content'][0]['marks'] = [
            ['type' => 'link', 'attrs' => ['href' => 'javascript:open()']],
        ];
        $this->postJson(self::API.'/drafts', ['form' => $form])
            ->assertUnprocessable()->assertJsonValidationErrors('form.description');
        $form = $this->complete();
        $form['description']['content'][] = ['type' => 'image', 'attrs' => ['src' => 'https://example.test/asset']];
        $this->postJson(self::API.'/drafts', ['form' => $form])
            ->assertUnprocessable()->assertJsonValidationErrors('form.description');
        $this->postJson(self::API.'/drafts', ['form' => ['application' => ['method' => 'external', 'external_url' => 'javascript:open()']]])
            ->assertUnprocessable()->assertJsonValidationErrors('form.application.external_url');
        $this->assertDatabaseCount('job_form_drafts', 0);
    }

    private function complete(): array
    {
        return [
            'title' => 'Platform engineer',
            'category_id' => Category::factory()->create()->id,
            'job_type_id' => JobType::factory()->create()->id,
            'language' => 'en', 'work_format' => 'remote', 'career_level' => 'senior',
            'description' => ['type' => 'doc', 'content' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => 'Build and maintain reliable software for our recruitment and analytics platform.']],
            ]]],
            'openings' => 3, 'priority' => 'high',
        ];
    }
}
