<?php

namespace Tests\Feature\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\EditorialBranches;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Icons\LucideIconCatalog;
use App\Support\Settings\EscoDataset;
use Database\Seeders\OccupationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OccupationCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_official_release_imports_relations_and_preserves_catalog_edits(): void
    {
        $this->seed(OccupationCatalogSeeder::class);

        $this->assertSame(19284, ReferenceSourceRecord::query()->count());
        $this->assertSame(3039, ReferenceSourceRecord::query()->where('uri', 'like', 'http://data.europa.eu/esco/occupation/%')->count());
        $this->assertSame(619, ReferenceEntry::query()->where('kind', 'isco_groups')->count());
        $release = app(OccupationRelease::class)->inspect(EscoDataset::open(database_path('data/occupations')));
        $this->assertSame(13939, $release['concepts']['skills']);
        $this->assertSame(640, $release['concepts']['skill_groups']);
        $this->assertCount(5, $release['untyped_occupation_skills']);
        $this->assertSame(13939, ReferenceSourceRecord::query()->where('source', 'esco')->whereRelation('reference', 'kind', 'skills')->count());
        $this->assertGreaterThan(100000, OccupationReferenceLink::query()->count());
        $this->assertSame(1047, ReferenceSourceRecord::query()->where('source', 'nace-2-1')->count());
        $this->assertGreaterThan(1200, ReferenceEntry::query()->where('kind', 'subcategories')->count());
        $this->getJson('/api/v1/public/references/categories?q=Artificial&locale=uk')->assertOk()
            ->assertJsonPath('data.0.name', 'Штучний інтелект і дані');
        $this->assertEditorialTree();
        $competency = ReferenceSourceRecord::query()->where('uri', 'http://data.europa.eu/esco/skill/629685b8-5f9e-4522-8cff-b3e2c4ec625a')
            ->with('reference')->firstOrFail()->reference;
        $dataAnalyst = ReferenceSourceRecord::query()->where('uri', 'http://data.europa.eu/esco/occupation/d3edb8f8-3a06-47a0-8fb9-9b212c006aa2')->firstOrFail();
        $this->assertTrue(OccupationReferenceLink::query()->where('reference_id', $competency->id)
            ->where('occupation_id', $dataAnalyst->reference_id)->where('kind', OccupationLinkKind::EssentialSkill)->exists());
        $nativeSkill = $competency->native_id;
        $this->getJson('/api/v1/professions/'.$dataAnalyst->reference_id.'/skills?q=digital+data+processing&locale=en')
            ->assertOk()->assertJsonFragment(['id' => $nativeSkill, 'name' => 'digital data processing', 'is_essential' => true]);

        $backend = ReferenceEntry::query()->where('code', 'backend-developer')->firstOrFail();
        $branches = '/api/v1/public/references/subcategories?q=software-development--backend-development&locale=';
        $this->getJson($branches.'lt')->assertOk()->assertJsonPath('data.0.name', 'Serverio dalies kūrimas');
        $this->getJson($branches.'ru')->assertOk()->assertJsonPath('data.0.name', 'Бэкенд-разработка');
        $api = ReferenceEntry::query()->where('code', 'software-development--api-development')->firstOrFail();
        $this->getJson('/api/v1/public/references/professions?parent_id='.$api->id.'&q=Backend')
            ->assertOk()->assertJsonPath('data.0.id', $backend->id);
        $this->getJson('/api/v1/public/references/professions/'.$backend->id.'/recommendations?locale=en')
            ->assertOk()->assertJsonPath('data.optional_skills.0.name', 'PHP')->assertJsonPath('data.certifications.0.name', 'Certified Kubernetes Application Developer')
            ->assertJsonPath('data.qualification_review', false);
        $this->getJson('/api/v1/public/references/positions?parent_id='.$backend->id.'&q=Laravel')
            ->assertOk()->assertJsonPath('data.0.code', 'laravel-developer');
        $software = ReferenceSourceRecord::query()->where('uri', 'http://data.europa.eu/esco/occupation/f2b15a0e-e65a-438a-affb-29b9d50b77d1')->firstOrFail();
        $power = ReferenceEntry::query()->where('kind', 'positions')->where('code', 'power-platform-developer')->firstOrFail();
        $url = '/api/v1/public/references/professions/'.$software->reference_id.'/recommendations';
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.certifications');
        $this->getJson($url.'?specialization_id='.$power->id)->assertOk()
            ->assertJsonPath('data.certifications.0.name', 'Microsoft Certified: Power Platform Developer Associate');
        $this->getJson('/api/v1/public/references/professions/'.$backend->id.'/recommendations?specialization_id='.$power->id)
            ->assertNotFound();
        $this->getJson('/api/v1/public/references/professions?q=film%20projectionist&locale=lt')
            ->assertOk()->assertJsonPath('data.0.name', 'kino mechanikas');
        $parent = ReferenceEntry::query()->where('kind', 'professions')->where('name', 'audio-visual technician')->firstOrFail();
        $projectionist = ReferenceEntry::query()->where('kind', 'professions')->where('name', 'projectionist')->firstOrFail();
        $this->getJson('/api/v1/public/references/positions?parent_id='.$parent->id.'&q=projectionist')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/references/positions?parent_id='.$parent->id.'&include_narrower=1&q=film%20projectionist&locale=lt')
            ->assertOk()->assertJsonPath('data.0.id', $projectionist->id)
            ->assertJsonPath('data.0.parent_id', $parent->id)->assertJsonPath('data.0.name', 'kino mechanikas');
        $this->assertTrue(ReferenceEntry::query()->whereKey($projectionist->id)->specializesOccupation($parent->id)->exists());
        $this->assertFalse(ReferenceEntry::query()->whereKey($projectionist->id)->specializesOccupation($backend->id)->exists());

        $architect = ReferenceEntry::query()->where('kind', 'professions')->where('name', 'architect')->firstOrFail();
        $brigadier = ReferenceEntry::query()->where('kind', 'professions')->where('name', 'brigadier')->firstOrFail();
        foreach ([$architect, $brigadier] as $profession) {
            $this->getJson('/api/v1/public/references/professions/'.$profession->id.'/recommendations')
                ->assertOk()->assertJsonPath('data.qualification_review', true);
        }
        $manager = ReferenceEntry::query()->where('kind', 'professions')->where('name', 'project manager')->firstOrFail();
        $this->getJson('/api/v1/public/references/professions/'.$manager->id.'/recommendations')
            ->assertOk()->assertJsonPath('data.qualification_review', false)
            ->assertJsonFragment(['name' => 'Project Management Professional (PMP)']);

        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/references/professions/'.$brigadier->id, ['active' => false])->assertOk();
        $this->getJson('/api/v1/public/references/professions/'.$brigadier->id.'/recommendations')->assertNotFound();
        $extendedLabel = str_repeat('pramonė ', 25).'ir technika';
        $this->patchJson('/api/v1/admin/references/professions/'.$backend->id, ['labels' => ['lt' => $extendedLabel]])
            ->assertOk()->assertJsonPath('data.labels.lt', $extendedLabel);
        $branch = $backend->parent;
        $branch->forceFill(['labels' => '{"en":"Edited branch"}'])->save();
        $source = ReferenceSourceRecord::query()->where('uri', 'http://data.europa.eu/esco/occupation/f2b15a0e-e65a-438a-affb-29b9d50b77d1')->firstOrFail();
        $identity = $source->reference_id;
        $links = OccupationReferenceLink::query()->count();
        // Simulate an existing installation classifying this untyped concept as a group.
        $competency->forceFill(['kind' => 'skill_groups', 'native_id' => null])->saveOrFail();
        $this->artisan('taxonomy:validate', ['--json' => true, '--examples' => 0])->assertFailed();
        $this->seed(OccupationCatalogSeeder::class);
        $this->assertSame($identity, $source->fresh()->reference_id);
        $this->assertSame($extendedLabel, json_decode($backend->fresh()->labels, true)['lt']);
        $this->assertSame('{"en":"Edited branch"}', $branch->fresh()->labels);
        $this->assertFalse((bool) $brigadier->fresh()->active);
        $this->assertSame($links, OccupationReferenceLink::query()->count());
        $this->assertSame('skills', $competency->fresh()->kind);
        $this->assertSame($nativeSkill, $competency->fresh()->native_id);
        $this->assertSame(19284, ReferenceSourceRecord::query()->count());

        $this->artisan('taxonomy:validate', ['--json' => true, '--examples' => 0])->assertSuccessful();
        foreach (['isco' => 'http://data.europa.eu/esco/isco/C2512', 'nace' => 'http://data.europa.eu/ux2/nace2.1/6210'] as $standard => $uri) {
            $classification = ReferenceSourceRecord::query()->where('uri', $uri)->with('reference')->firstOrFail()->reference;
            $this->assertNotNull($classification->parent_id);
            $classification->forceFill(['parent_id' => null])->saveOrFail();
            $this->artisan('taxonomy:check-'.$standard, ['--json' => true, '--examples' => 0])->assertFailed();
        }
    }

    private function assertEditorialTree(): void
    {
        $manifest = EditorialBranches::read();
        $locales = ['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'];
        $categories = ReferenceEntry::query()->where('kind', 'categories')->whereIn('code', array_keys($manifest))
            ->where('active', true)->get()->keyBy('code');
        $branches = ReferenceEntry::query()->where('kind', 'subcategories')->whereIn('parent_id', $categories->modelKeys())
            ->where('active', true)->get()->keyBy('code');
        $parents = ReferenceEntry::query()->where('kind', 'professions')->where('active', true)
            ->withoutInactiveAncestors()->distinct()->pluck('parent_id');
        $secondary = OccupationReferenceLink::query()->enabled()->where('kind', OccupationLinkKind::Category)
            ->whereHas('occupation', static fn ($entries) => $entries->where('kind', 'professions')->where('active', true)->withoutInactiveAncestors())
            ->distinct()->pluck('reference_id');
        $populated = $parents->merge($secondary)->flip();
        $icons = LucideIconCatalog::manifest()['directions'];

        $this->assertCount(65, $manifest);
        $this->assertSame(1315, array_sum(array_map(count(...), $manifest)));
        foreach ($manifest as $root => $children) {
            $category = $categories->get($root);
            $this->assertNotNull($category, $root);
            $this->assertNull($category->parent_id, $root);
            $this->assertSame([], array_diff($locales, array_keys(json_decode($category->labels, true, flags: JSON_THROW_ON_ERROR))), $root);
            $this->assertSame($icons[$root], $category->default_icon_code);
            $this->assertSame($category->default_icon_code, LucideIconCatalog::canonical($category->default_icon_code));
            foreach ($children as $code => $labels) {
                $branch = $branches->get($code);
                $this->assertNotNull($branch, $code);
                $this->assertSame($category->id, $branch->parent_id, $code);
                $this->assertSame([], array_diff($locales, array_keys(json_decode($branch->labels, true, flags: JSON_THROW_ON_ERROR))), $code);
                $this->assertSame($labels['en'], $branch->name, $code);
                $this->assertTrue($populated->has($branch->id), $code);
            }
        }
    }
}
