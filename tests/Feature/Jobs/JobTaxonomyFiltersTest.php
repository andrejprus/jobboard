<?php

namespace Tests\Feature\Jobs;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class JobTaxonomyFiltersTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = '/api/v1/public/jobs';

    private const SAVED = '/api/v1/candidate/saved-searches';

    private const MATCHES = '/api/v1/candidate/saved-matches';

    private function path(string $code): array
    {
        $catalog = app(ReferenceCatalog::class);
        $root = $catalog->write('categories', null, ['name' => $code.' department']);
        $branch = $catalog->write('subcategories', null, ['name' => $code.' services', 'parent_id' => $root->registry_id]);
        $role = $catalog->write('professions', null, ['name' => $code.' engineer', 'parent_id' => $branch->id]);
        $position = $catalog->write('positions', null, ['name' => $code.' specialist', 'parent_id' => $role->id]);

        return [
            'category_id' => $root->id, 'subcategory_id' => $branch->id,
            'profession_id' => $role->id, 'specialization_id' => $position->id,
        ];
    }

    public function test_direct_job_api_and_private_copy_preserve_the_same_path_and_priorities_as_the_editor(): void
    {
        $route = '/api/v1/employer/jobs';
        $path = $this->path('Analytics');
        $extra = Category::factory()->create();
        $cert = app(ReferenceCatalog::class)->write('certifications', null, ['name' => 'Analytics associate']);
        [$primary, $secondary] = Skill::factory()->count(2)->create();
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $payload = $path + [
            'title' => 'Product insights lead', 'company_name' => $owner->company->name, 'location' => 'Vilnius',
            'description' => 'Measure how teams use a reporting product.', 'job_type_id' => JobType::factory()->create()->id,
            'required_skill_ids' => [$primary->id], 'preferred_skill_ids' => [$secondary->id],
            'additional_category_ids' => [$extra->id], 'preferred_certification_ids' => [$cert->id],
        ];
        $this->postJson($route, ['preferred_skill_ids' => [$primary->id]] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('preferred_skill_ids');
        $job = $this->postJson($route, $payload)->assertCreated()->assertJsonPath('data.form.specialization_id', $path['specialization_id'])
            ->assertJsonPath('data.form.additional_category_ids', [$extra->id])->assertJsonCount(2, 'data.skills')
            ->assertJsonPath('data.form.preferred_certification_ids', [$cert->id])->json('data');
        $detail = $route.'/'.$job['id'];
        $this->patchJson($detail, ['required_certification_ids' => [$cert->id]])->assertUnprocessable()
            ->assertJsonValidationErrors('required_certification_ids.0');
        $this->patchJson($detail, ['preferred_skill_ids' => [99999999]])->assertUnprocessable()
            ->assertJsonValidationErrors('preferred_skill_ids.0');
        $this->patchJson($detail, ['required_skill_ids' => [$secondary->id], 'preferred_skill_ids' => [$primary->id]])->assertOk()
            ->assertJsonPath('data.form.required_skill_ids', [$secondary->id]);
        $copy = $this->postJson($detail.'/actions', ['action' => 'copy'])->assertCreated()
            ->assertJsonPath('data.lifecycle', 'draft')->assertJsonPath('data.form.profession_id', $path['profession_id'])
            ->assertJsonPath('data.form.specialization_id', $path['specialization_id'])
            ->assertJsonPath('data.form.preferred_certification_ids', [$cert->id])
            ->assertJsonPath('data.form.additional_category_ids', [$extra->id])
            ->assertJsonPath('data.form.required_skill_ids', [$secondary->id])->json('data');
        $this->getJson(self::INDEX.'/'.$copy['slug'])->assertNotFound();
        $this->patchJson($detail, ['skills' => [$primary->id]])->assertOk()->assertJsonCount(1, 'data.skills')
            ->assertJsonPath('data.form.required_skill_ids', [])->assertJsonPath('data.form.preferred_skill_ids', [$primary->id]);
        $this->getJson($route.'/'.$copy['id'])->assertOk()->assertJsonCount(2, 'data.skills');
    }

    public function test_an_additional_category_must_be_a_current_branch_of_the_selected_profession(): void
    {
        $path = $this->path('Analytics');
        $extra = $this->path('Business intelligence');
        $wrong = $this->path('Marine transport');
        $role = ReferenceEntry::query()->findOrFail($path['profession_id']);
        $link = $role->outgoingLinks()->save((new OccupationReferenceLink)->forceFill([
            'reference_id' => $extra['subcategory_id'], 'kind' => 'category', 'enabled' => true,
        ]));
        $route = '/api/v1/employer/jobs';
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $payload = $path + [
            'title' => 'Data analyst', 'company_name' => $owner->company->name, 'location' => 'Vilnius',
            'description' => 'Analyse product data, reporting weekly.', 'job_type_id' => JobType::factory()->create()->id,
            'additional_category_ids' => [$extra['category_id']],
        ];
        $this->postJson($route, ['additional_category_ids' => [$wrong['category_id']]] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('additional_category_ids.0');
        $unclassified = array_diff_key($payload, ['profession_id' => null, 'specialization_id' => null]);
        $this->postJson($route, $unclassified)->assertUnprocessable()->assertJsonValidationErrors('additional_category_ids.0');
        $ref = '/api/v1/public/references/professions?include_paths=1&parent_id='.$path['subcategory_id'].'&ids[]='.$role->id;
        $this->getJson($ref)->assertOk()->assertJsonCount(1, 'data.0.paths')
            ->assertJsonPath('data.0.related_category_ids', [$path['category_id'], $extra['category_id']]);
        $job = $this->postJson($route, $payload)->assertCreated()
            ->assertJsonPath('data.form.additional_category_ids', [$extra['category_id']])->json('data.id');
        $this->patchJson($route.'/'.$job, ['additional_category_ids' => [$extra['category_id'], $wrong['category_id']]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_category_ids.1');
        $link->forceFill(['enabled' => false])->save();
        $this->patchJson($route.'/'.$job, ['additional_category_ids' => [$extra['category_id']]])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_category_ids.0');
        $this->patchJson($route.'/'.$job, ['additional_category_ids' => []])->assertOk()
            ->assertJsonPath('data.form.additional_category_ids', []);
    }

    private function listing(array $path, array $attributes = [], array $extra = []): JobListing
    {
        $job = JobListing::factory()->published()->create(['category_id' => $path['category_id'], 'title' => 'Open position', ...$attributes]);
        unset($path['category_id']);
        $job->jobFormDetails()->create(['data' => [...$path, 'additional_category_ids' => $extra]]);

        return $job;
    }

    public function test_primary_and_additional_categories_match_once_and_only_with_active_publication(): void
    {
        $design = $this->path('Design');
        $data = $this->path('Data');
        $job = $this->listing($design, extra: [$data['category_id']]);
        $this->listing($design);
        $this->listing($data, ['expires_at' => now()->subMinute()]);
        $this->getJson(self::INDEX.'?category_id='.$data['category_id'])->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $job->id);
        $this->getJson(self::INDEX.'?'.http_build_query(array_diff_key($design, ['specialization_id' => true])))->assertOk()
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_same_vacancy_is_counted_once_in_all_its_public_categories(): void
    {
        $first = $this->path('Software');
        $second = $this->path('Engineering');
        $job = $this->listing($first, extra: [$second['category_id'], $first['category_id']]);
        $this->listing($first, ['is_draft' => true], [$second['category_id']]);
        $api = '/api/v1/public/job-discovery/categories';
        $this->getJson($api)->assertOk()->assertJsonCount(2, 'data.children')
            ->assertJsonPath('data.children.0.jobs_count', 1)->assertJsonPath('data.children.1.jobs_count', 1);
        $this->getJson($api.'/'.$second['category_id'])->assertOk()
            ->assertJsonPath('data.jobs_count', 1)->assertJsonPath('data.companies.0.id', $job->company_id)
            ->assertJsonPath('data.companies.0.jobs_count', 1)->assertJsonPath('data.latest_jobs.0.id', $job->id);
        $this->getJson('/api/v1/job-categories/'.$second['category_id'])->assertOk()->assertJsonPath('data.jobs_count', 1);
        $roots = Category::query()->whereKey([$first['category_id'], $second['category_id']])
            ->with(['listedJobs' => fn ($postings) => $postings->availableForDiscovery()])->get();
        foreach ($roots as $category) {
            $this->assertSame([$job->id], $category->listedJobs->modelKeys());
            $this->assertSame([$job->id], $category->listedJobs()->availableForDiscovery()->get()->modelKeys());
        }
    }

    public function test_category_facets_only_describe_real_openings_and_do_not_create_a_navigation_level(): void
    {
        $path = $this->path('Software');
        $region = $this->geographicRegion('LT', 'LT-FACETS', 'East');
        $city = $this->geographicCity($region, 'Hilltop');
        $address = ['country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id];
        $this->listing([...$path, 'location' => $address]);
        $this->listing([...$path, 'location' => $address], ['paused_at' => now()]);
        $this->listing([...$this->path('Research'), 'location' => $address]);
        $this->getJson('/api/v1/public/job-discovery/categories/'.$path['category_id'])->assertOk()
            ->assertJsonCount(1, 'data.cities')
            ->assertJsonPath('data.cities.0.jobs_count', 1)
            ->assertJsonPath('data.cities.0.country_code', 'LT')
            ->assertJsonPath('data.cities.0.region_id', $region->id)
            ->assertJsonCount(1, 'data.popular_professions')
            ->assertJsonPath('data.popular_professions.0.id', $path['profession_id'])
            ->assertJsonPath('data.popular_professions.0.jobs_count', 1)
            ->assertJsonCount(1, 'data.children')->assertJsonPath('data.children.0.kind', 'subcategories');
        $this->getJson(self::INDEX.'?'.http_build_query(['category_id' => $path['category_id'],
            'country_code' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id]))->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_hierarchy_selection_allows_legacy_titles_only_in_the_correct_category(): void
    {
        $path = $this->path('Platform');
        unset($path['specialization_id']);
        $legacy = JobListing::factory()->published()->create(['category_id' => $path['category_id'], 'title' => 'Senior platform engineer']);
        $other = $this->path('Studio');
        $this->listing($other, ['title' => 'Platform engineer']);
        $this->listing($other, ['title' => 'Platform engineer', 'category_id' => $path['category_id']]);
        $this->getJson(self::INDEX.'?'.http_build_query($path))->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $legacy->id);
    }

    public function test_group_filters_use_or_within_dimensions_and_and_between_dimensions_in_saved_matches(): void
    {
        $a = $this->path('Platform');
        $b = $this->path('Database');
        $c = $this->path('Marketing');
        $skill = Skill::factory()->create();
        $filters = [
            'category_ids' => [$a['category_id'], $b['category_id']],
            'subcategory_ids' => [$a['subcategory_id'], $b['subcategory_id']],
            'profession_ids' => [$a['profession_id'], $b['profession_id']],
            'skills' => [$skill->id],
        ];
        Sanctum::actingAs($this->seeker());
        $this->postJson(self::SAVED, ['title' => 'Engineering', ...$filters])->assertCreated()
            ->assertJsonPath('data.filters.profession_ids', $filters['profession_ids']);
        $this->travel(2)->seconds();
        foreach ([$a, $b, $c] as $path) {
            $this->listing($path)->skills()->attach($skill);
        }
        $this->listing($a);
        $query = http_build_query($filters);
        foreach ([self::INDEX.'?'.$query, '/api/v1/candidate/jobs?'.$query, self::MATCHES] as $endpoint) {
            $this->getJson($endpoint)->assertOk()->assertJsonPath('meta.total', 2);
        }
        $this->getJson(self::INDEX.'?'.http_build_query(['profession_ids' => [$a['profession_id'], $a['profession_id']]]))
            ->assertUnprocessable();
        $this->getJson(self::INDEX.'?'.http_build_query(['category_ids' => [99999999]]))->assertUnprocessable();
        $this->getJson(self::INDEX.'?'.http_build_query(['profession_ids' => [$a['subcategory_id']]]))->assertUnprocessable();
        $this->getJson(self::INDEX.'?'.http_build_query(['subcategory_ids' => range(1, 21)]))->assertUnprocessable();
    }

    public function test_specialization_preserves_branch_and_hidden_references_never_leak_from_public_form_or_saved_matches(): void
    {
        $a = $this->path('Platform');
        $b = $this->path('Database');
        Sanctum::actingAs($this->seeker());
        $this->postJson(self::SAVED, ['title' => 'Engineering', ...$a])->assertCreated()
            ->assertJsonPath('data.filters.specialization_id', $a['specialization_id']);
        $this->travel(2)->seconds();
        $job = $this->listing($a, extra: [$b['category_id']]);
        $this->listing($b);
        foreach ([self::INDEX, '/api/v1/candidate/jobs'] as $index) {
            $this->getJson($index.'?'.http_build_query($a))->assertOk()->assertJsonCount(4, 'filter_labels')
                ->assertJsonFragment(['field' => 'profession_id', 'value' => (string) $a['profession_id'], 'label' => 'Platform engineer']);
        }
        $this->getJson(self::SAVED)->assertOk()->assertJsonCount(4, 'data.0.filter_labels')
            ->assertJsonFragment(['field' => 'specialization_id', 'value' => (string) $a['specialization_id'], 'label' => 'Platform specialist']);
        $this->getJson(self::INDEX.'?specialization_id='.$a['specialization_id'])->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $job->id);
        $this->getJson(self::INDEX.'?'.http_build_query([...$a, 'specialization_id' => $b['specialization_id']]))->assertUnprocessable();
        $this->getJson(self::MATCHES)->assertOk()->assertJsonPath('meta.total', 1);
        $detail = self::INDEX.'/'.$job->slug;
        $this->getJson($detail)->assertOk()->assertJsonPath('data.specialization.name', 'Platform specialist')
            ->assertJsonPath('data.form.specialization_id', $a['specialization_id'])
            ->assertJsonPath('data.form.additional_category_ids', [$b['category_id']]);
        ReferenceEntry::query()->findOrFail($a['subcategory_id'])->forceFill(['active' => false])->save();
        ReferenceEntry::query()->where('kind', 'categories')->where('native_id', $b['category_id'])->sole()->forceFill(['active' => false])->save();
        $this->getJson($detail)->assertOk()->assertJsonMissingPath('data.specialization')->assertJsonMissingPath('data.profession')
            ->assertJsonMissingPath('data.form.subcategory_id')->assertJsonMissingPath('data.form.profession_id')
            ->assertJsonMissingPath('data.form.specialization_id')->assertJsonPath('data.form.additional_category_ids', []);
        $this->getJson(self::MATCHES)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson(self::SAVED)->assertOk()->assertJsonPath('data.0.filters.profession_id', $a['profession_id'])
            ->assertJsonCount(1, 'data.0.filter_labels')->assertJsonPath('data.0.filter_labels.0.label', 'Platform department');
        $this->getJson(self::INDEX.'?specialization_id='.$a['specialization_id'])->assertUnprocessable();
    }
}
