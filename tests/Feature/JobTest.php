<?php

namespace Tests\Feature;

use App\Enums\Jobs\JobStatus;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private JobType $type;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::factory()->create(['name' => 'Engineering']);
        $this->type = JobType::factory()->create(['name' => 'Full-time']);
    }

    private function jobFor(User $employer, array $attributes = []): JobListing
    {
        return JobListing::factory()->create([
            'company_id' => $employer->company->id,
            'category_id' => $this->category->id,
            'job_type_id' => $this->type->id,
            ...$attributes,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return [
            'title' => 'Senior Laravel Developer',
            'company_name' => 'Acme Corp',
            'description' => 'Build great things.',
            'location' => 'Remote',
            'salary_range' => '$100k - $120k',
            'category_id' => $this->category->id,
            'job_type_id' => $this->type->id,
            ...$overrides,
        ];
    }

    public function test_legacy_job_writes_bound_description_without_revalidating_omitted_values(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $tooLong = str_repeat('ž', 30_001);

        $this->postJson('/api/jobs', $this->payload(['description' => $tooLong]))
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->postJson('/api/jobs', $this->payload(['description' => str_repeat('ž', 30_000)]))
            ->assertCreated();

        $job = $this->jobFor($owner, ['description' => $tooLong]);
        $this->putJson('/api/jobs/'.$job->id, ['title' => 'Updated title'])->assertOk();
        $this->assertSame($tooLong, $job->refresh()->description);
        $this->putJson('/api/jobs/'.$job->id, ['description' => $tooLong.'!'])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->assertSame($tooLong, $job->refresh()->description);
    }

    // ---- index -------------------------------------------------------------------------

    public function test_index_lists_only_active_jobs_as_a_paginated_resource_collection(): void
    {
        $employer = $this->employer();
        $active = $this->jobFor($employer, ['title' => 'Open role']);
        $this->jobFor($employer, ['title' => 'Closed role', 'status' => 'closed']);

        $response = $this->getJson('/api/jobs');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.title', 'Open role')
            ->assertJsonPath('data.0.company.name', $employer->company->name)
            ->assertJsonPath('data.0.category', 'Engineering')
            ->assertJsonPath('data.0.type', 'Full-time')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta']);
    }

    public function test_index_paginates_ten_jobs_per_page_newest_first(): void
    {
        $employer = $this->employer();
        foreach (range(1, 12) as $i) {
            $this->jobFor($employer, ['title' => "Job {$i}", 'created_at' => now()->subMinutes(20 - $i)]);
        }

        $this->getJson('/api/jobs')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.title', 'Job 12')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/jobs?page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.title', 'Job 1')
            ->assertJsonPath('meta.current_page', 2);
    }

    public function test_index_filters_by_search_category_and_type(): void
    {
        $employer = $this->employer();
        $otherCategory = Category::factory()->create();
        $otherType = JobType::factory()->create();
        $php = $this->jobFor($employer, ['title' => 'PHP Developer', 'description' => 'Backend work']);
        $design = $this->jobFor($employer, ['title' => 'Designer', 'description' => 'Figma', 'category_id' => $otherCategory->id]);
        $contract = $this->jobFor($employer, ['title' => 'Writer', 'description' => 'Docs', 'job_type_id' => $otherType->id]);

        $this->getJson('/api/jobs?search=php')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $php->id);
        $this->getJson('/api/jobs?search=figma')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $design->id);
        $this->getJson('/api/jobs?category_id='.$otherCategory->id)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $design->id);
        $this->getJson('/api/jobs?type='.$otherType->id)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $contract->id);
        $this->getJson('/api/jobs?search=nothing-matches')->assertJsonCount(0, 'data');
    }

    // ---- show --------------------------------------------------------------------------

    public function test_show_returns_the_job_by_slug_with_skills(): void
    {
        $employer = $this->employer();
        $job = $this->jobFor($employer, ['slug' => 'php-dev-abc123', 'status' => 'closed']);
        $skill = Skill::factory()->create(['name' => 'PHP']);
        $job->skills()->attach($skill);

        $this->getJson('/api/jobs/php-dev-abc123')
            ->assertOk()
            ->assertJsonPath('data.id', $job->id)
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.skills', [['id' => $skill->id, 'name' => 'PHP']]);
    }

    public function test_show_returns_404_json_for_an_unknown_slug(): void
    {
        $this->getJson('/api/jobs/does-not-exist')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_regression_job_resource_exposes_ids_company_details_and_skills(): void
    {
        $employer = $this->employer();
        $employer->company->update(['website' => 'https://acme.test', 'description' => 'We build rockets.', 'logo' => 'https://acme.test/logo.png']);
        $job = $this->jobFor($employer, ['created_at' => '2026-01-02 03:04:05']);
        $skills = Skill::factory()->count(2)->create();
        $job->skills()->attach($skills);

        $data = $this->getJson('/api/jobs/'.$job->slug)->assertOk()->json('data');

        $this->assertSame($job->id, $data['id']);
        $this->assertSame($this->category->id, $data['category_id']);
        $this->assertSame($this->type->id, $data['job_type_id']);
        $this->assertSame('Engineering', $data['category']);
        $this->assertSame('Full-time', $data['type']);
        $this->assertSame('2026-01-02T03:04:05+00:00', $data['posted_at']);
        $this->assertSame('2026-01-02T03:04:05+00:00', $data['created_at']);
        $this->assertSame([
            'id' => $employer->company->id,
            'name' => $employer->company->name,
            'slug' => $employer->company->slug,
            'logo' => 'https://acme.test/logo.png',
            'website' => 'https://acme.test',
            'description' => 'We build rockets.',
        ], $data['company']);
        $this->assertEqualsCanonicalizing(
            $skills->map(fn (Skill $s) => ['id' => $s->id, 'name' => $s->name])->all(),
            $data['skills'],
        );
    }

    // ---- store -------------------------------------------------------------------------

    public function test_regression_store_job_strips_company_name_and_skills_from_the_insert(): void
    {
        $employer = $this->employer();
        $employer->company->update(['name' => 'Acme Corp']);
        $skills = Skill::factory()->count(2)->create();
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/jobs', $this->payload(['skills' => $skills->modelKeys()]));

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Senior Laravel Developer')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.company.id', $employer->company->id)
            ->assertJsonPath('data.category', 'Engineering')
            ->assertJsonPath('data.type', 'Full-time')
            ->assertJsonCount(2, 'data.skills');

        $job = JobListing::findOrFail($response->json('data.id'));
        $this->assertStringStartsWith('senior-laravel-developer-', $job->slug);
        $this->assertSame($job->slug, $response->json('data.slug'));
        $this->assertEqualsCanonicalizing($skills->modelKeys(), $job->skills->modelKeys());
        $this->assertSame('Acme Corp', $employer->company->fresh()->name);
    }

    public function test_jobs_belong_to_the_chosen_company_without_overwriting_another(): void
    {
        $employer = $this->employer();
        $first = $employer->company;
        $second = Company::factory()->create(['user_id' => $employer->id, 'name' => 'Second team']);
        Sanctum::actingAs($employer);
        $payload = $this->payload(['company_name' => $second->name]);
        $this->postJson('/api/jobs', $payload)->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->postJson('/api/jobs', $payload + ['company_id' => $second->id])
            ->assertCreated()->assertJsonPath('data.company.id', $second->id);
        self::assertSame($first->name, $first->fresh()->name);
        self::assertSame(1, $second->jobs()->count());
    }

    public function test_store_renames_the_company_when_company_name_changes(): void
    {
        $employer = $this->employer();
        $oldSlug = $employer->company->slug;
        Sanctum::actingAs($employer);

        $this->postJson('/api/jobs', $this->payload(['company_name' => 'Renamed Inc']))->assertCreated()
            ->assertJsonPath('data.company.name', 'Renamed Inc')
            ->assertJsonPath('data.skills', []);

        $company = $employer->company->fresh();
        $this->assertSame('Renamed Inc', $company->name);
        $this->assertStringStartsWith('renamed-inc-', $company->slug);
        $this->assertNotSame($oldSlug, $company->slug);
    }

    public function test_store_creates_a_company_for_an_employer_without_one(): void
    {
        $employer = $this->employerWithoutCompany();
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/jobs', $this->payload(['company_name' => 'Fresh Start']))->assertCreated();

        $company = $employer->fresh()->company;
        $this->assertNotNull($company);
        $this->assertSame('Fresh Start', $company->name);
        $this->assertSame('Default company profile.', $company->description);
        $this->assertSame($company->id, $response->json('data.company.id'));
    }

    public function test_store_validates_the_payload(): void
    {
        Sanctum::actingAs($this->employer());

        $this->postJson('/api/jobs', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'company_name', 'description', 'location', 'category_id', 'job_type_id']);

        $this->postJson('/api/jobs', $this->payload([
            'category_id' => 999,
            'job_type_id' => 999,
            'skills' => [999],
            'title' => str_repeat('x', 256),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id', 'job_type_id', 'skills.0', 'title']);

        $this->assertDatabaseCount(JobListing::class, 0);
    }

    public function test_store_is_for_employers_only(): void
    {
        $this->postJson('/api/jobs', $this->payload())->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->postJson('/api/jobs', $this->payload())
            ->assertForbidden()
            ->assertJson(['message' => 'This action is only available to employers.']);

        $this->assertDatabaseCount(JobListing::class, 0);
    }

    // ---- update ------------------------------------------------------------------------

    public function test_regression_update_job_route_is_implemented(): void
    {
        $employer = $this->employer();
        $job = $this->jobFor($employer, ['title' => 'Old title', 'slug' => 'old-title-abc123']);
        $old = Skill::factory()->create();
        $new = Skill::factory()->create();
        $job->skills()->attach($old);
        $otherCategory = Category::factory()->create(['name' => 'Design']);
        Sanctum::actingAs($employer);

        $this->putJson("/api/jobs/{$job->id}", [
            'title' => 'New title',
            'status' => 'closed',
            'salary_range' => null,
            'category_id' => $otherCategory->id,
            'skills' => [$new->id],
            'company_name' => 'Ignored Name',
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $job->id)
            ->assertJsonPath('data.title', 'New title')
            ->assertJsonPath('data.slug', 'old-title-abc123')
            ->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.salary_range', null)
            ->assertJsonPath('data.category', 'Design')
            ->assertJsonPath('data.skills', [['id' => $new->id, 'name' => $new->name]]);

        $job->refresh();
        $this->assertSame('New title', $job->title);
        $this->assertSame('old-title-abc123', $job->slug);
        $this->assertSame(JobStatus::Closed, $job->status);
        $this->assertSame([$new->id], $job->skills->modelKeys());
        $this->assertNotSame('Ignored Name', $employer->company->fresh()->name);
    }

    public function test_update_keeps_skills_when_absent_and_clears_them_with_an_empty_array(): void
    {
        $employer = $this->employer();
        $job = $this->jobFor($employer);
        $skill = Skill::factory()->create();
        $job->skills()->attach($skill);
        Sanctum::actingAs($employer);

        $this->putJson("/api/jobs/{$job->id}", ['location' => 'Berlin'])
            ->assertOk()
            ->assertJsonPath('data.location', 'Berlin')
            ->assertJsonCount(1, 'data.skills');
        $this->assertSame([$skill->id], $job->skills()->pluck((new Skill)->getQualifiedKeyName())->all());

        $this->putJson("/api/jobs/{$job->id}", ['skills' => []])
            ->assertOk()
            ->assertJsonPath('data.skills', []);
        $this->assertSame(0, $job->skills()->count());
    }

    public function test_update_validates_the_payload(): void
    {
        $employer = $this->employer();
        $job = $this->jobFor($employer);
        Sanctum::actingAs($employer);

        $this->putJson("/api/jobs/{$job->id}", [
            'title' => '',
            'status' => 'archived',
            'category_id' => 999,
            'skills' => [999],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'status', 'category_id', 'skills.0']);
    }

    public function test_update_is_limited_to_the_owning_employer(): void
    {
        $owner = $this->employer();
        $job = $this->jobFor($owner, ['title' => 'Original']);

        $this->putJson("/api/jobs/{$job->id}", ['title' => 'Hacked'])->assertUnauthorized();

        Sanctum::actingAs($this->employer());
        $this->putJson("/api/jobs/{$job->id}", ['title' => 'Hacked'])
            ->assertForbidden()
            ->assertJson(['message' => 'You can only edit your own job listings.']);

        Sanctum::actingAs($this->employerWithoutCompany());
        $this->putJson("/api/jobs/{$job->id}", ['title' => 'Hacked'])->assertForbidden();

        Sanctum::actingAs($this->seeker());
        $this->putJson("/api/jobs/{$job->id}", ['title' => 'Hacked'])->assertForbidden();

        $this->assertSame('Original', $job->fresh()->title);
    }

    public function test_update_returns_404_for_a_missing_job(): void
    {
        Sanctum::actingAs($this->employer());

        $this->putJson('/api/jobs/999', ['title' => 'x'])->assertNotFound()->assertJsonStructure(['message']);
    }

    // ---- destroy -----------------------------------------------------------------------

    public function test_destroy_deletes_the_owners_job(): void
    {
        $employer = $this->employer();
        $job = $this->jobFor($employer);
        Sanctum::actingAs($employer);

        $this->deleteJson("/api/jobs/{$job->id}")
            ->assertOk()
            ->assertExactJson(['message' => 'Job deleted successfully']);

        $this->assertModelMissing($job);
    }

    public function test_destroy_rejects_other_employers_and_missing_jobs(): void
    {
        $job = $this->jobFor($this->employer());

        Sanctum::actingAs($this->employer());
        $this->deleteJson("/api/jobs/{$job->id}")
            ->assertForbidden()
            ->assertJson(['message' => 'You can only delete your own job listings.']);
        $this->deleteJson('/api/jobs/999')->assertNotFound();

        Sanctum::actingAs($this->seeker());
        $this->deleteJson("/api/jobs/{$job->id}")->assertForbidden();

        $this->assertModelExists($job);
    }

    public function test_regression_destroy_job_by_employer_without_company_is_forbidden(): void
    {
        $job = $this->jobFor($this->employer());
        Sanctum::actingAs($this->employerWithoutCompany());

        $this->deleteJson("/api/jobs/{$job->id}")
            ->assertForbidden()
            ->assertJsonStructure(['message']);

        $this->assertModelExists($job);
    }

    public function test_store_update_and_destroy_require_authentication(): void
    {
        $job = $this->jobFor($this->employer());

        $this->postJson('/api/jobs', $this->payload())->assertUnauthorized();
        $this->putJson("/api/jobs/{$job->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/jobs/{$job->id}")->assertUnauthorized();
        $this->assertSame(1, Company::count());
    }
}
