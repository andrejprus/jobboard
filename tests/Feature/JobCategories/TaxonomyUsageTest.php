<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\WriteReference;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class TaxonomyUsageTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = '/api/v1/admin/';

    public function test_registry_keys_narrow_the_existing_admin_catalogs_with_their_own_permissions_and_redactions(): void
    {
        $manager = $this->admin();
        Sanctum::actingAs($manager);
        $write = app(WriteReference::class);
        $root = $write->run('categories', null, ['name' => 'Sound production']);
        $group = $write->run('subcategories', null, ['name' => 'Studio', 'parent_id' => $root->registry_id]);
        $role = $write->run('professions', null, ['name' => 'Engineer', 'labels' => ['de' => 'Tonmeister'], 'parent_id' => $group->registry_id]);
        $specialty = $write->run('positions', null, ['name' => 'Mastering', 'parent_id' => $role->id]);
        $write->run('professions', $role->id, ['sort_order' => 3]);
        $job = JobListing::factory()->published()->create(['category_id' => $root->id]);
        $job->jobFormDetails()->create(['data' => [
            'subcategory_id' => $group->id, 'profession_id' => $role->id, 'specialization_id' => $specialty->id,
        ]]);
        JobListing::factory()->published()->create();
        $candidate = $this->seeker();
        $candidate->careerProfile()->updateOrCreate([], ['data' => ['profession_code' => $role->code, 'phone' => 'sensitive-private-number']]);
        $this->seeker();

        Sanctum::actingAs($this->employer());
        $url = static fn (string $catalog, int $id) => self::PREFIX.$catalog.'?reference_id='.$id;
        $context = self::PREFIX.'taxonomy/entries/'.$role->id;
        $this->getJson($context)->assertForbidden();
        foreach (['jobs', 'candidates', 'audit-log'] as $catalog) {
            $this->getJson($url($catalog, $role->id))->assertForbidden();
        }

        Sanctum::actingAs($manager);
        foreach (['jobs', 'candidates', 'audit-log'] as $catalog) {
            $this->getJson($url($catalog, 9999999))->assertJsonValidationErrors('reference_id');
        }
        foreach ([$root, $group, $role, $specialty] as $entry) {
            $this->getJson($url('jobs', $entry->registry_id))->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $job->id);
        }
        $this->app->setLocale('de');
        $this->getJson($context, ['Accept-Language' => 'de'])->assertOk()
            ->assertJsonPath('data.name', 'Tonmeister')
            ->assertJsonPath('data.registry_id', $role->id)
            ->assertJsonPath('data.sources', [])
            ->assertJsonMissingPath('data.search_terms');
        $this->getJson(self::PREFIX.'taxonomy/entries/9999999')->assertNotFound();
        foreach ([$root, $group, $role] as $entry) {
            $this->getJson($url('candidates', $entry->registry_id), ['Accept-Language' => 'de'])->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.id', $candidate->id)->assertJsonPath('data.0.category', 'Tonmeister')
                ->assertJsonMissingPath('data.0.email')
                ->assertDontSee('sensitive-private-number');
        }
        $this->getJson($url('audit-log', $role->id))->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.action', 'reference.updated')
            ->assertJsonPath('data.1.action', 'reference.created');
    }

    public function test_history_and_certificates_are_traceable_without_returning_private_evidence(): void
    {
        Sanctum::actingAs($this->admin());
        $write = app(WriteReference::class);
        $category = $write->run('categories', null, ['name' => 'Event production']);
        $group = $write->run('subcategories', null, ['name' => 'Production planning', 'parent_id' => $category->registry_id]);
        $role = $write->run('professions', null, ['name' => 'Planner', 'parent_id' => $group->registry_id]);
        $specialty = $write->run('positions', null, ['name' => 'Stage planner', 'parent_id' => $role->id]);
        $cert = $write->run('certifications', null, ['name' => 'Stage management']);
        $candidate = $this->seeker();
        $candidate->careerEntries()->create(['type' => 'work', 'data' => ['profession_code' => $role->code, 'specialization_id' => $specialty->id]]);
        $candidate->careerEntries()->create(['type' => 'certificate', 'data' => ['certification_id' => $cert->id, 'credential_id' => 'private-exam-result']]);
        $this->seeker();
        $job = JobListing::factory()->published()->create();
        $job->jobFormDetails()->create(['data' => ['preferred_certification_ids' => [$cert->id]]]);
        foreach ([$category, $group, $role, $specialty, $cert] as $entry) {
            $this->getJson(self::PREFIX.'candidates?reference_id='.$entry->registry_id)->assertOk()
                ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id)
                ->assertJsonMissingPath('data.0.history')->assertDontSee('private-exam-result');
        }
        $this->getJson(self::PREFIX.'jobs?reference_id='.$cert->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $job->id);
    }

    public function test_a_description_patch_updates_only_the_selected_language_and_keeps_parallel_edits(): void
    {
        Sanctum::actingAs($this->admin());
        $write = app(WriteReference::class);
        $category = $write->run('categories', null, ['name' => 'Navigation']);
        $role = $write->run('professions', null, ['name' => 'Navigator', 'parent_id' => $category->registry_id,
            'description_labels' => ['de' => 'Plant die Route.', 'en' => 'Plans a route.']]);
        $url = self::PREFIX.'references/professions/'.$role->id;
        $this->patchJson($url, ['description_labels' => ['en' => 'Charts the route.']])->assertOk()
            ->assertJsonPath('data.description_labels.de', 'Plant die Route.');
        $this->patchJson($url, ['description_labels' => ['lt' => 'Sudaro maršrutą.']])->assertOk()
            ->assertJsonPath('data.description_labels.en', 'Charts the route.')
            ->assertJsonPath('data.description_labels.lt', 'Sudaro maršrutą.');
        $this->patchJson($url, ['description_labels' => ['en' => ' ']])->assertJsonValidationErrors('description_labels.en');
    }
}
