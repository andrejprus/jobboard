<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\WriteReference;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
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

    public function test_context_reports_provenance_by_active_locale_including_missing_values(): void
    {
        Sanctum::actingAs($this->admin());
        $write = app(WriteReference::class);
        $category = $write->run('categories', null, ['name' => 'Navigation']);
        $role = $write->run('professions', null, [
            'name' => 'Navigator', 'parent_id' => $category->registry_id,
            'labels' => ['de' => 'Navigator', 'en' => 'Navigator', 'fr' => 'Navigateur'],
        ]);
        $record = ReferenceEntry::query()->findOrFail($role->id);
        $record->forceFill(['description_labels' => json_encode([
            'en' => 'Plans a route.', 'de' => 'Plant die Route.',
        ], JSON_THROW_ON_ERROR)])->save();
        $record->sourceRecords()->save((new ReferenceSourceRecord)->forceFill([
            'source' => 'esco', 'version' => 'fixture', 'uri' => 'https://example.test/occupations/navigator',
            'metadata' => [
                'seeded' => [
                    'labels' => ['en' => hash('xxh3', 'Navigator'), 'de' => hash('xxh3', 'Navigator'), 'fr' => hash('xxh3', 'Navigateur')],
                    'description_labels' => ['en' => hash('xxh3', 'Plans a route.'), 'de' => hash('xxh3', 'Plant die Route.')],
                ],
                'translation_sources' => ['en' => 'official', 'de' => 'editorial', 'fr' => 'official'],
                'description_sources' => ['en' => 'official', 'de' => 'editorial'],
            ],
        ]));
        $this->patchJson(self::PREFIX.'references/professions/'.$role->id, [
            'description_labels' => ['en' => 'Charts a route.'],
        ])->assertOk();

        $context = $this->getJson(self::PREFIX.'taxonomy/entries/'.$role->id, ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.sources.0.description_source', 'editor')
            ->assertJsonPath('data.sources.0.label_source', 'official');
        $origins = collect($context->json('data.translation_origins'))->keyBy('locale');
        $this->assertSame(['locale' => 'en', 'label_source' => 'official', 'description_source' => 'editor'], $origins->get('en'));
        $this->assertSame(['locale' => 'de', 'label_source' => 'editorial', 'description_source' => 'editorial'], $origins->get('de'));
        $this->assertSame(['locale' => 'fr', 'label_source' => 'official', 'description_source' => null], $origins->get('fr'));
        $this->assertSame(['locale' => 'lt', 'label_source' => null, 'description_source' => null], $origins->get('lt'));
    }

    public function test_tree_and_quality_count_only_valid_distinct_links(): void
    {
        Sanctum::actingAs($this->admin());
        $write = app(WriteReference::class);
        $root = $write->run('categories', null, ['name' => 'Surveying']);
        $branch = $write->run('subcategories', null, ['name' => 'Marine surveying', 'parent_id' => $root->registry_id]);
        $primary = $write->run('professions', null, ['name' => 'Marine surveyor', 'parent_id' => $branch->id]);
        $secondary = $write->run('professions', null, ['name' => 'Hydrographic surveyor', 'parent_id' => $root->registry_id]);
        $skill = $write->run('skills', null, ['name' => 'Survey the seabed']);
        $isco = (new ReferenceEntry)->forceFill(['kind' => 'isco_groups', 'code' => 'isco-fixture', 'name' => 'Surveyors']);
        $isco->save();
        $link = static fn (int $role, int $target, OccupationLinkKind $kind, bool $enabled = true) => ReferenceEntry::query()->findOrFail($role)
            ->outgoingLinks()->save((new OccupationReferenceLink)->forceFill(['reference_id' => $target, 'kind' => $kind, 'enabled' => $enabled]));
        $link($primary->id, $branch->id, OccupationLinkKind::Category);
        $link($secondary->id, $branch->id, OccupationLinkKind::Category);
        $link($primary->id, $isco->id, OccupationLinkKind::Classification);
        $link($secondary->id, $isco->id, OccupationLinkKind::Classification, false);
        $link($secondary->id, $branch->id, OccupationLinkKind::Classification);
        $link($primary->id, $skill->registry_id, OccupationLinkKind::EssentialSkill);
        $link($secondary->id, $branch->id, OccupationLinkKind::EssentialSkill);

        $tree = self::PREFIX.'taxonomy/tree';
        $this->getJson($tree.'?parent_id='.$root->registry_id.'&q=marine-surveying')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.registry_id', $branch->id)
            ->assertJsonPath('data.0.professions_count', 2);
        $this->getJson($tree.'?parent_id='.$branch->id)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(self::PREFIX.'taxonomy/quality')->assertOk()->assertJsonPath('data.counts.isco_mappings', 1)
            ->assertJsonPath('data.problems.without_skills', 1)->assertJsonPath('data.problems.empty_branches', 0);
        $this->getJson(self::PREFIX.'taxonomy/entries/'.$secondary->id)->assertOk()->assertJsonPath('data.classifications', []);
        $this->getJson($tree.'?issue=without_skills')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.registry_id', $secondary->id);
    }
}
