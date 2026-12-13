<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Services\JobCategories\LpkDataset;
use Database\Seeders\SystemReferencesSeeder;
use Database\Seeders\SystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

final class ReferenceCatalogTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    public function test_only_lpk_professions_expose_four_digit_sodra_codes_without_losing_leading_zeroes(): void
    {
        app(ImportLpkCatalog::class)->run(LpkDataset::read(LpkDataset::locales()));
        $public = '/api/v1/public/references/';
        $admin = '/api/v1/admin/references/';
        $this->getJson($public.'professions?locale=lt&include_paths=1&q=833204')
            ->assertOk()->assertJsonPath('data.0.code', '833204')
            ->assertJsonPath('data.0.name', 'Sunkiasvorio sunkvežimio vairuotojas')
            ->assertJsonPath('data.0.sodra_k6', '8332');
        $this->getJson($public.'professions?codes[]=011001')
            ->assertOk()->assertJsonPath('data.0.sodra_k6', '0110');
        $this->getJson($public.'subcategories?codes[]=8332')
            ->assertOk()->assertJsonPath('data.0.lpk', true)->assertJsonMissingPath('data.0.sodra_k6');

        Sanctum::actingAs($this->admin());
        $this->getJson($admin.'professions?codes[]=833204')
            ->assertOk()->assertJsonPath('data.0.sodra_k6', '8332');
        $branch = ReferenceEntry::query()->fromLpk()->where('code', '8332')->sole();
        $custom = $this->postJson($admin.'professions', [
            'code' => '888888', 'name' => 'Local transport role', 'parent_id' => $branch->id,
        ])->assertCreated()->assertJsonMissingPath('data.sodra_k6')->json('data.id');
        $this->getJson($public.'professions?ids[]='.$custom)
            ->assertOk()->assertJsonPath('data.0.code', '888888')->assertJsonMissingPath('data.0.sodra_k6');
    }

    public function test_taxonomy_icons_inherit_and_reset_without_seeding_overrides(): void
    {
        $this->seed(SystemReferencesSeeder::class);
        Sanctum::actingAs($this->admin());
        $category = Category::query()->where('slug', 'engineering')->firstOrFail();
        $root = '/api/v1/admin/references/categories/'.$category->id;
        $categoryRegistry = $this->patchJson($root, ['active' => true])->assertOk()
            ->assertJsonPath('data.icon', 'lucide:cog')->assertJsonPath('data.icon_code', null)
            ->json('data.registry_id');

        $this->patchJson($root, ['icon_code' => 'lucide:server'])->assertOk()
            ->assertJsonPath('data.icon', 'lucide:server')->assertJsonPath('data.default_icon', 'lucide:cog');
        $this->seed(SystemReferencesSeeder::class);
        $this->getJson('/api/v1/public/references/categories?q=engineering')->assertOk()
            ->assertJsonPath('data.0.icon', 'lucide:server')->assertJsonMissingPath('data.0.icon_code');

        $branch = $this->postJson('/api/v1/admin/references/subcategories', ['name' => 'Infrastructure', 'parent_id' => $categoryRegistry])
            ->assertCreated()->assertJsonPath('data.icon', 'lucide:server')->json('data.id');
        $profession = $this->postJson('/api/v1/admin/references/professions', ['name' => 'Reliability engineer', 'parent_id' => $branch, 'icon_code' => 'lucide:wrench'])
            ->assertCreated()->assertJsonPath('data.icon', 'lucide:wrench')->assertJsonPath('data.default_icon', 'lucide:server')->json('data.id');
        $specialization = $this->postJson('/api/v1/admin/references/positions', ['name' => 'Platform reliability', 'parent_id' => $profession])
            ->assertCreated()->assertJsonPath('data.icon', 'lucide:wrench')->json('data.id');

        $this->patchJson('/api/v1/admin/references/professions/'.$profession, ['icon_code' => null])->assertOk()
            ->assertJsonPath('data.icon', 'lucide:server')->assertJsonPath('data.icon_code', null);
        $this->patchJson($root, ['icon_code' => 'lucide:unsupported-reference-fixture'])->assertUnprocessable()
            ->assertJsonValidationErrors('icon_code');
        $this->patchJson($root, ['icon_code' => null])->assertOk()->assertJsonPath('data.icon', 'lucide:cog');
        $this->getJson('/api/v1/public/references/positions?ids[]='.$specialization)->assertOk()
            ->assertJsonPath('data.0.icon', 'lucide:cog');

        $job = JobListing::factory()->published()->for($category)->create();
        $job->jobFormDetails()->create(['data' => ['subcategory_id' => $branch]]);
        $this->getJson('/api/v1/public/home')->assertOk()->assertJsonPath('data.categories.0.icon', 'lucide:cog');
        $this->getJson('/api/v1/public/job-discovery/categories/'.$category->id)->assertOk()
            ->assertJsonPath('data.hierarchy.0.icon', 'lucide:cog')->assertJsonPath('data.children.0.icon', 'lucide:cog');
    }

    public function test_a_profession_links_to_a_native_category_and_exposes_localized_metadata(): void
    {
        $category = Category::factory()->create(['name' => 'Hospitality']);
        Sanctum::actingAs($this->admin());
        $categoryOption = $this->patchJson('/api/v1/admin/references/categories/'.$category->id, ['active' => true])
            ->assertOk()->json('data');
        $this->assertSame($category->id, $categoryOption['id']);
        $this->assertIsInt($categoryOption['registry_id']);

        $profession = $this->postJson('/api/v1/admin/references/professions', [
            'code' => 'concierge', 'parent_id' => $categoryOption['registry_id'], 'sort_order' => 17,
            'name' => 'Concierge', 'labels' => ['fr' => 'Personnel de conciergerie'],
            'description' => 'Guest support', 'description_labels' => ['fr' => 'Assistance aux clients'],
        ])->assertCreated()->assertJsonPath('data.description_labels.fr', 'Assistance aux clients')
            ->assertJsonPath('data.parent_name', 'Hospitality')->json('data.id');

        $this->getJson('/api/v1/public/references/professions?locale=fr-CA&q=conciergerie&parent_id='.$categoryOption['registry_id'])
            ->assertOk()->assertJsonPath('data.0.id', $profession)
            ->assertJsonPath('data.0.code', 'concierge')
            ->assertJsonPath('data.0.name', 'Personnel de conciergerie')
            ->assertJsonPath('data.0.description', 'Assistance aux clients')
            ->assertJsonPath('data.0.parent_id', $categoryOption['registry_id'])
            ->assertJsonPath('data.0.parent_kind', 'categories')
            ->assertJsonPath('data.0.is_active', true)
            ->assertJsonPath('data.0.sort_order', 17)
            ->assertJsonStructure(['data' => [['created_at', 'updated_at']]]);

        $this->getJson('/api/v1/public/references/professions?q=not-present')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/references/professions?q='.str_repeat('a', 101))->assertUnprocessable()
            ->assertJsonValidationErrors('q');

        $this->postJson('/api/v1/admin/references/positions', ['code' => 'night-concierge', 'name' => 'Night concierge', 'parent_id' => $profession])
            ->assertCreated()->assertJsonPath('data.parent_id', $profession);
        $this->patchJson('/api/v1/admin/references/categories/'.$category->id, ['active' => false])->assertOk();
        $this->getJson('/api/v1/public/references/positions?parent_id='.$profession)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/references/professions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_geography_keeps_existing_codes_and_supplies_stable_codes_for_uncoded_entries(): void
    {
        $region = $this->geographicRegion('LT', 'LT-REFERENCE', 'Fixture region');
        $city = $this->geographicCity($region, 'Fixture city');
        $city->forceFill(['code' => null])->saveOrFail();

        $this->getJson('/api/v1/public/references/regions?parent_id='.$region->country_id)
            ->assertOk()->assertJsonFragment(['id' => $region->id, 'code' => 'lt-reference']);
        $this->getJson('/api/v1/public/references/cities?parent_id='.$region->id)
            ->assertOk()->assertJsonPath('data.0.code', 'city-'.$city->id)
            ->assertJsonPath('data.0.parent_kind', 'regions')
            ->assertJsonPath('data.0.is_active', true)
            ->assertJsonStructure(['data' => [['created_at', 'updated_at']]]);
    }

    public function test_synonyms_are_read_from_the_canonical_skill_and_follow_parent_activity(): void
    {
        $skill = Skill::factory()->create(['name' => 'Job Skills']);
        SkillSynonym::factory()->for($skill)->create(['name' => 'Terminology']);
        $other = Skill::factory()->create();
        SkillSynonym::factory()->for($other)->create(['name' => 'Independent terms']);

        $this->getJson('/api/v1/public/references/skill_synonyms?parent_id='.$skill->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Terminology')
            ->assertJsonPath('data.0.parent_id', $skill->id)->assertJsonPath('data.0.parent_kind', 'skills');

        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/references/skills/'.$skill->id, ['labels' => ['lt' => 'Terminų tvarkymas']])->assertOk();
        $this->getJson('/api/v1/public/references/skills?locale=lt&q=terminology&per_page=20')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $skill->id)
            ->assertJsonPath('data.0.name', 'Terminų tvarkymas');
        $this->getJson('/api/v1/public/references/language_levels?locale=lt&q=native')
            ->assertOk()->assertJsonPath('data.0.name', 'Gimtoji kalba');
        $this->postJson('/api/v1/admin/references/skill_synonyms', ['name' => 'Unlinked'])->assertMethodNotAllowed();
        $this->postJson('/api/v1/admin/references/application_statuses', ['name' => 'Unsupported status'])->assertMethodNotAllowed();
        $this->patchJson('/api/v1/admin/references/skills/'.$skill->id, ['active' => false])->assertOk();
        $this->getJson('/api/v1/public/references/skills?locale=lt&q=terminology')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/references/skill_synonyms?parent_id='.$skill->id)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_builtin_options_are_available_and_replay_preserves_administrator_values(): void
    {
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'languages', 'code' => 'fr']);
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'currencies', 'code' => 'pln']);
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'education_levels', 'code' => 'bachelor']);
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'experience_levels', 'code' => 'senior']);
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'rejection_reasons', 'code' => 'requirements_not_met']);

        $category = Category::factory()->create(['name' => 'Hospitality', 'slug' => 'hospitality']);
        $this->assertDatabaseMissing(ReferenceEntry::class, ['kind' => 'categories', 'native_id' => $category->id]);

        ReferenceEntry::query()->where(['kind' => 'currencies', 'code' => 'pln'])->update([
            'name' => 'Polish currency', 'active' => false, 'sort_order' => 999,
        ]);
        (require database_path('migrations/2026_12_24_000800_normalize_reference_catalogs.php'))->up();

        $this->assertDatabaseHas(ReferenceEntry::class, [
            'kind' => 'currencies', 'code' => 'pln', 'name' => 'Polish currency', 'active' => false, 'sort_order' => 999,
        ]);
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'categories', 'native_id' => $category->id, 'code' => 'hospitality']);
        $this->assertSame(1, Category::query()->count());
        $this->getJson('/api/v1/public/references/currencies?locale=pl')->assertOk()->assertJsonMissing(['code' => 'pln']);
    }

    public function test_public_reference_search_matches_translated_stock_labels(): void
    {
        $examples = [
            ['work_formats', 'hybrid', 'en', 'Hybrid'],
            ['work_formats', 'onsite', 'de', 'Vor Ort'],
            ['currencies', 'usd', 'es', 'Dólar estadounidense'],
            ['work_formats', 'remote', 'et', 'Kaugtöö'],
            ['education_levels', 'secondary', 'fr', 'Enseignement secondaire'],
            ['industries', 'healthcare', 'it', 'Sanità'],
            ['benefits', 'health_insurance', 'lt', 'Sveikatos draudimas'],
            ['work_formats', 'remote', 'lv', 'Attālināti'],
            ['languages', 'fr', 'pl', 'Francuski'],
            ['contract_types', 'fixed_term', 'pt', 'Contrato a termo'],
            ['experience_levels', 'executive', 'ru', 'Высшее руководство'],
            ['work_formats', 'onsite', 'uk', 'В офісі'],
        ];

        foreach ($examples as [$kind, $code, $locale, $label]) {
            $parameters = http_build_query(['locale' => $locale, 'q' => $label]);
            $this->getJson("/api/v1/public/references/{$kind}?{$parameters}")
                ->assertOk()
                ->assertJsonPath('data.0.code', $code)
                ->assertJsonPath('data.0.name', $label);
        }
    }

    public function test_stock_translation_replay_preserves_existing_labels_and_metadata(): void
    {
        $reference = ReferenceEntry::query()->where(['kind' => 'industries', 'code' => 'technology']);
        $id = (clone $reference)->value('id');
        $reference->update([
            'labels' => json_encode(['fr' => 'Numérique', 'Lt' => 'IT sektorius', 'fr-CA' => 'Technologies'], JSON_THROW_ON_ERROR),
            'sort_order' => 999,
            'active' => false,
            'description' => 'Custom description',
        ]);
        $retitled = ReferenceEntry::query()->where(['kind' => 'currencies', 'code' => 'pln']);
        $retitled->update(['name' => 'Polish currency', 'labels' => '{}']);
        $manualId = ReferenceEntry::query()->insertGetId([
            'kind' => 'professions', 'code' => 'technology', 'name' => 'Information technology',
        ]);
        $category = Category::factory()->create(['name' => 'Custom Design', 'slug' => 'design']);
        $staleNativeReference = ReferenceEntry::query()->where(['kind' => 'categories', 'code' => 'design']);
        ReferenceEntry::query()->insert([
            'kind' => 'categories', 'native_id' => $category->id, 'code' => 'design', 'name' => 'Design',
        ]);

        $migration = require database_path('migrations/2026_12_24_020700_localize_search_filter_references.php');
        $migration->up();
        $saved = $reference->first();
        $labels = json_decode($saved->labels, true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Numérique', $labels['fr']);
        $this->assertSame('IT sektorius', $labels['Lt']);
        $this->assertArrayNotHasKey('lt', $labels);
        $this->assertSame('Technologies', $labels['fr-CA']);
        $this->assertSame('Informationstechnologie', $labels['de']);
        $this->assertSame($id, $saved->id);
        $this->assertSame(999, $saved->sort_order);
        $this->assertFalse((bool) $saved->active);
        $this->assertSame('Custom description', $saved->description);
        $this->assertSame('{}', $retitled->value('labels'));
        $this->assertSame('{}', $staleNativeReference->value('labels'));
        $this->assertDatabaseHas(ReferenceEntry::class, ['id' => $manualId, 'labels' => '{}']);

        $migration->up();
        $this->assertEquals($saved, $reference->first());
        $migration->down();
        $this->assertEquals($saved, $reference->first());
    }

    public function test_system_seeder_registers_localized_native_categories_and_employment_types(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(SystemSeeder::class);

        $category = Category::query()->where('slug', 'engineering')->firstOrFail();
        $employmentType = JobType::query()->where('slug', 'full-time')->firstOrFail();

        $this->getJson('/api/v1/public/references/categories?locale=fr&q=Ingénierie')->assertOk()
            ->assertJsonPath('data.0.id', $category->id)->assertJsonPath('data.0.name', 'Ingénierie, conception et automatisation');
        $this->getJson('/api/v1/public/references/employment_types?locale=de&q=Vollzeit')->assertOk()
            ->assertJsonPath('data.0.id', $employmentType->id)->assertJsonPath('data.0.name', 'Vollzeit');
    }

    public function test_currency_can_be_added_only_with_a_supported_iso_code(): void
    {
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/v1/admin/references/currencies', ['name' => 'Invalid', 'code' => 'zzz'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/admin/references/currencies', ['name' => 'Missing code'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/admin/references/currencies', ['name' => 'Indian rupee', 'code' => 'inr'])
            ->assertCreated()->assertJsonPath('data.code', 'inr');
    }

    public function test_catalog_translation_and_parent_metadata_do_not_add_queries_per_row(): void
    {
        $category = Category::factory()->create();
        Sanctum::actingAs($this->admin());
        $parent = $this->patchJson('/api/v1/admin/references/categories/'.$category->id, ['active' => true])
            ->assertOk()->json('data.registry_id');
        $insertProfession = fn (int $number) => $this->postJson('/api/v1/admin/references/professions', [
            'code' => 'auditor-'.$number, 'parent_id' => $parent,
            'name' => 'Auditor '.$number, 'labels' => ['lt' => 'Auditorius '.$number],
            'description_labels' => ['lt' => 'Patikros'],
        ])->assertCreated();

        $insertProfession(1);
        $this->readLocalizedProfessions($parent, 1);
        $sqlCount = $this->readLocalizedProfessions($parent, 1);

        foreach (range(2, 20) as $number) {
            $insertProfession($number);
        }

        $this->assertSame($sqlCount, $this->readLocalizedProfessions($parent, 20));
    }

    private function readLocalizedProfessions(int $parent, int $count): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->getJson('/api/v1/public/references/professions?locale=lt&q=auditorius&per_page=50&parent_id='.$parent)
                ->assertOk()->assertJsonCount($count, 'data')
                ->assertJsonPath('data.0.parent_kind', 'categories')->assertJsonPath('data.0.description', 'Patikros');

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
