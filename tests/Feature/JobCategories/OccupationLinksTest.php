<?php

namespace Tests\Feature\JobCategories;

use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\JobCategories\OccupationPath;
use Database\Seeders\OccupationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OccupationLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_existing_links_on_upgrade_and_rollback(): void
    {
        $profession = $this->addReference('professions');
        $skill = $this->addReference('skills');
        $indexes = require database_path('migrations/2026_12_28_000016_index_occupation_synonyms_and_imports.php');
        $indexes->down();
        $migration = require database_path('migrations/2026_12_26_000110_allow_editing_occupation_links.php');
        $migration->down();

        $values = ['occupation_id' => $profession->id, 'kind' => 'essential_skill', 'reference_id' => $skill->id];
        OccupationReferenceLink::query()->insert($values);
        $migration->up();
        $this->assertTrue(OccupationReferenceLink::query()->where($values)->firstOrFail()->enabled);

        $migration->down();
        $this->assertFalse(Schema::hasColumn((new OccupationReferenceLink)->getTable(), 'enabled'));
        $this->assertTrue(OccupationReferenceLink::query()->where($values)->exists());
        $migration->up();
        $indexes->up();
        $this->assertTrue(OccupationReferenceLink::query()->enabled()->where($values)->exists());
    }

    public function test_admin_adds_and_disables_seeded_branches_without_recreating_professions(): void
    {
        $this->seed(OccupationCatalogSeeder::class);
        $profession = $this->reference('professions', 'backend-developer');
        $api = $this->reference('subcategories', 'software-development--api-development');
        $integration = $this->reference('subcategories', 'software-development--software-integration');
        $path = $this->path($profession, 'category');
        $apiBranch = '/api/v1/public/references/professions?parent_id='.$api->id.'&ids[]='.$profession->id;
        $integrationBranch = '/api/v1/public/references/professions?parent_id='.$integration->id.'&ids[]='.$profession->id;

        $this->getJson($path)->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson($path)->assertForbidden();
        $this->patchJson($path, ['revision' => str_repeat('0', 64), 'reference_ids' => []])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $before = $this->getJson($path)->assertOk()->assertJsonFragment(['id' => $api->id])->json('data');
        $previousIds = array_column($before['entries'], 'id');
        $this->getJson($apiBranch)->assertOk()->assertJsonPath('data.0.id', $profession->id);

        $this->getJson($apiBranch.'&include_paths=1&locale=en')->assertOk()
            ->assertJsonPath('data.0.paths.0.subcategory_id', $api->id)
            ->assertJsonPath('data.0.paths.0.category_name', 'Software development')
            ->assertJsonPath('data.0.subcategory_id', $api->id)
            ->assertJsonCount(1, 'data.0.paths');
        $global = '/api/v1/public/references/professions?include_paths=1&ids[]='.$profession->id;
        $branches = $this->getJson($global)->assertOk()->json('data.0.paths');
        $this->assertContains($api->id, array_column($branches, 'subcategory_id'));
        $this->assertGreaterThan(1, count($branches));
        $this->assertCount(count(array_unique(array_column($branches, 'subcategory_id'))), $branches);
        $selected = ['subcategory_code' => $api->code, 'profession_code' => $profession->code];
        $codes = OccupationPath::codes($selected);
        $this->assertSame('software-development', $codes['category_key']);
        $this->assertSame($api->code, $codes['subcategory_code']);
        $this->assertSame($api->id, OccupationPath::resolve($codes)['subcategory_id']);
        $this->assertSame(null, OccupationPath::codes(['category_key' => null], [
            'category_key' => $codes['category_key'], 'profession_code' => $profession->code,
        ])['profession_code']);
        $replacement = array_values(array_diff($previousIds, [$api->id]));
        $replacement[] = $integration->id;
        $input = ['revision' => $before['revision'], 'reference_ids' => $replacement];
        $current = $this->patchJson($path, $input)->assertOk()->json('data');
        $this->assertNotContains($api->id, array_column($current['entries'], 'id'));
        $this->assertContains($integration->id, array_column($current['entries'], 'id'));
        $this->patchJson($path, $input)->assertConflict();
        $this->getJson($apiBranch)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($integrationBranch)->assertOk()->assertJsonPath('data.0.id', $profession->id);
        $branches = $this->getJson($global)->assertOk()->json('data.0.paths');
        $this->assertNotContains($api->id, array_column($branches, 'subcategory_id'));
        $this->assertContains($integration->id, array_column($branches, 'subcategory_id'));

        $this->seed(OccupationCatalogSeeder::class);
        $this->getJson($path)->assertOk()->assertExactJson(['data' => $current]);
        $restored = $this->patchJson($path, ['revision' => $current['revision'], 'reference_ids' => $previousIds])->assertOk()->json('data');
        $this->assertSame($before, $restored);
    }

    public function test_link_kinds_validate_targets_and_feed_the_existing_recommendations(): void
    {
        Sanctum::actingAs($this->admin());
        $profession = $this->addReference('professions');
        $skill = $this->addReference('skills');
        $certificate = $this->addReference('certifications');
        $industry = $this->addReference('industries');
        $empty = hash('sha256', '');

        foreach ([
            'essential_skill' => $skill, 'certification' => $certificate, 'industry' => $industry,
        ] as $kind => $target) {
            $this->patchJson($this->path($profession, $kind), ['revision' => $empty, 'reference_ids' => [$target->id]])
                ->assertOk()->assertJsonPath('data.entries.0.id', $target->id);
        }

        $this->getJson('/api/v1/public/references/professions/'.$profession->id.'/recommendations')
            ->assertOk()->assertJsonPath('data.essential_skills.0.id', $skill->id)
            ->assertJsonPath('data.certifications.0.id', $certificate->id);

        $this->patchJson($this->path($profession, 'optional_skill'), ['revision' => $empty, 'reference_ids' => [$skill->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('reference_ids');
        $this->patchJson($this->path($profession, 'category'), ['revision' => $empty, 'reference_ids' => [$industry->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('reference_ids');
        $this->patchJson($this->path($profession, 'broader'), ['revision' => $empty, 'reference_ids' => [$industry->id]])->assertNotFound();
        $this->getJson($this->path($industry, 'industry'))->assertNotFound();
    }

    private function path(ReferenceEntry $profession, string $kind): string
    {
        return '/api/v1/admin/references/professions/'.$profession->id.'/links/'.$kind;
    }

    private function reference(string $kind, string $code): ReferenceEntry
    {
        return ReferenceEntry::query()->where('kind', $kind)->where('code', $code)->firstOrFail();
    }

    private function addReference(string $kind): ReferenceEntry
    {
        $id = ReferenceEntry::query()->insertGetId(['kind' => $kind, 'code' => 'test-'.$kind, 'name' => ucfirst($kind)]);

        return ReferenceEntry::query()->findOrFail($id);
    }
}
