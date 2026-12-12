<?php

namespace Tests\Feature\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind as Link;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\OccupationImport;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Queries\JobCategories\TaxonomyQuality;
use App\Services\JobCategories\EditorialBranches;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationRelease;
use App\Support\Settings\EscoDataset;
use Database\Seeders\ProfessionalTaxonomySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ProfessionalTaxonomyTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_category_and_profession_relationship_api_preserves_distinct_ids_and_all_paths(): void
    {
        $this->seed(ProfessionalTaxonomySeeder::class);
        $category = $this->entry('categories', 'software-development');
        $branch = $this->entry('subcategories', 'software-development--backend-development');
        $backend = $this->entry('professions', 'backend-developer');
        $laravel = $this->entry('positions', 'laravel-developer');
        $base = '/api/v1/job-categories/'.$category->native_id;
        $role = '/api/v1/professions/'.$backend->id;

        $this->getJson('/api/v1/job-categories?per_page=3')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 106);
        $this->getJson($base)->assertOk()->assertJsonPath('data.id', $category->native_id)
            ->assertJsonPath('data.code', $category->code)->assertJsonPath('data.children_count', 32)->assertJsonPath('data.jobs_count', 0);
        $this->getJson($base.'/children?q=backend&locale=lt')->assertOk()
            ->assertJsonPath('data.0.id', $branch->id)->assertJsonPath('data.0.name', 'Serverio dalies kūrimas');
        $this->getJson($base.'/professions?q=Laravel&subcategory_id='.$branch->id)
            ->assertOk()->assertJsonPath('data.0.id', $backend->id)->assertJsonPath('data.0.category_id', $category->native_id);
        $wrong = $this->entry('subcategories', 'it-infrastructure--cloud-engineering');
        $this->getJson($base.'/professions?subcategory_id='.$wrong->id)->assertNotFound();
        $this->getJson('/api/v1/professions?per_page=1')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/professions/search?q=Laravel&locale=de')->assertOk()
            ->assertJsonPath('data.0.name', 'Backend-Entwickler')->assertJsonCount(3, 'data.0.paths');
        $this->getJson('/api/v1/professions/search?q=PHP%20programmer&locale=lt')->assertOk()
            ->assertJsonFragment(['id' => $backend->id]);
        $this->getJson($role.'/specializations?q=PHP%20programmer&locale=ru')->assertOk()
            ->assertJsonPath('data.0.code', 'php-developer');
        $this->getJson($role.'?locale=en')->assertOk()->assertJsonPath('data.name', 'Backend developer')
            ->assertJsonPath('data.jobs_count', 0)->assertJsonMissingPath('data.metadata');
        $this->getJson($role.'/categories?per_page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.subcategory_id', $branch->id);
        $this->getJson($role.'/specializations?q=Laravel&locale=ru')->assertOk()
            ->assertJsonPath('data.0.id', $laravel->id)->assertJsonPath('data.0.name', 'Laravel-разработчик');
        $this->getJson($role.'/skills?per_page=50&locale=en&specialization_id='.$laravel->id)->assertOk()
            ->assertJsonFragment(['name' => 'Eloquent ORM'])->assertJsonFragment(['name' => 'PHPUnit'])
            ->assertJsonFragment(['name' => 'PHP'])->assertJsonFragment(['name' => 'SQLite'])
            ->assertJsonPath('data.0.is_essential', false);
        $this->getJson($role.'/certifications?locale=uk')->assertOk()
            ->assertJsonPath('data.0.name', 'Сертифікований розробник застосунків Kubernetes (CKAD)');
        $this->getJson($role.'/skills?specialization_id='.$this->entry('positions', 'android-developer')->id)->assertNotFound();

        $lpk = $this->entry('professions', '251203');
        $this->getJson('/api/v1/public/references/professions?q=Software%20developer&locale=en&per_page=5')->assertOk()
            ->assertJsonFragment(['id' => $lpk->id]);
        $esco = ReferenceSourceRecord::query()->where('uri', 'http://data.europa.eu/esco/occupation/f2b15a0e-e65a-438a-affb-29b9d50b77d1')->firstOrFail();
        $this->getJson('/api/v1/professions/'.$lpk->id.'/related?locale=en')->assertOk()
            ->assertJsonFragment(['id' => $esco->reference_id]);
        $this->getJson('/api/v1/professions/'.$esco->reference_id.'/related?locale=en')->assertOk()->assertJsonFragment(['code' => '251203']);
        $this->getJson('/api/v1/professions/'.$lpk->id)->assertOk()
            ->assertJsonPath('data.classifications.0.isco_code', '2512');
        $this->getJson('/api/v1/professions/search?q=f2b15a0e-e65a-438a-affb-29b9d50b77d1')->assertOk()
            ->assertJsonFragment(['id' => $esco->reference_id]);
        $this->getJson('/api/v1/skills/search?q=SQLite&locale=lt')->assertOk()->assertJsonPath('data.0.name', 'SQLite');
        $this->getJson('/api/v1/industries?per_page=3')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/professions?per_page=500')->assertUnprocessable();
        $this->getJson('/api/v1/job-categories/0/children')->assertNotFound();
        $category->forceFill(['active' => false])->save();
        foreach ([$base, $base.'/children', $base.'/professions', $role, $role.'/specializations', $role.'/skills', $role.'/categories', $role.'/related', $role.'/certifications'] as $url) {
            $this->getJson($url)->assertNotFound();
        }
    }

    public function test_taxonomy_seeder_matches_release_preserves_admin_decisions_and_reports_missing_taxonomy_translation(): void
    {
        $this->artisan('taxonomy:import-esco', ['--dry-run' => true, '--source' => 'database/data/occupations'])->assertSuccessful();
        $this->assertSame(0, OccupationImport::query()->count());
        $this->artisan('taxonomy:import-esco', ['--locale' => 'unknown'])->assertExitCode(2);
        $this->seed(ProfessionalTaxonomySeeder::class);
        $expected = (new OccupationRelease)->inspect(EscoDataset::open(database_path('data/occupations')));
        $summary = app(TaxonomyQuality::class)->summary();
        $covers = Category::query()->with('coverImage.asset')->get(['id', 'slug']);
        $this->assertGreaterThanOrEqual(106, $covers->count());
        $this->assertSame($covers->count(), $covers->pluck('coverImage.asset.sha256')->filter()->unique()->count());
        $this->assertSame(65, count(EditorialBranches::read()));
        $this->assertSame(1315, array_sum(array_map(count(...), EditorialBranches::read())));
        $this->assertSame($expected['concepts']['professions'], $summary['counts']['esco_occupations']);
        $this->assertSame($expected['concepts']['isco'], $summary['counts']['isco_groups']);
        $this->assertSame($expected['concepts']['skill_groups'], $summary['counts']['skill_groups']);
        $this->assertSame(2608 + $expected['concepts']['professions'], $summary['counts']['isco_mappings']);
        $this->assertSame(0, $summary['problems']['without_skills']);
        $this->assertSame(0, $summary['problems']['without_category']);
        $this->assertSame(0, $summary['problems']['invalid_parent']);
        $this->assertSame(0, $summary['problems']['duplicate_codes']);
        $this->assertSame(7, $summary['problems']['empty_branches']);
        $this->assertSame(0, $summary['translations']['missing'], json_encode($summary['translations']));
        $this->assertSame(0, $summary['translations']['by_kind']['subcategories']);
        $this->assertSame(0, $summary['translations']['by_kind']['positions']);
        $this->assertSame(0, $summary['translations']['by_kind']['certifications']);
        $this->assertSame(0, $summary['translations']['by_kind']['categories']);
        $this->assertSame(0, $summary['translations']['by_kind']['industries']);
        $this->assertSame(2608, ReferenceEntry::query()->where('kind', 'professions')->fromLpk()->count());
        $this->assertSame(0, ReferenceEntry::query()->where('kind', 'professions')->fromLpk()
            ->whereDoesntHave('outgoingLinks', fn ($query) => $query->enabled()->where('kind', Link::Classification)
                ->whereRelation('reference', 'kind', 'isco_groups'))->count());
        $this->assertSame(2608, ReferenceSourceRecord::query()->where('source', LpkDataset::SOURCE)
            ->whereRelation('reference', 'kind', 'professions')->distinct()->count('reference_id'));
        $this->assertSame($expected['checksum'], $summary['dataset']['checksum']);
        $this->assertSame(1, OccupationImport::query()->count());

        $id = $this->entry('professions', '251203')->id;
        $skill = OccupationReferenceLink::query()->where('occupation_id', $id)->where('kind', Link::EssentialSkill)->firstOrFail();
        $skill->forceFill(['enabled' => false])->save();
        $alias = OccupationSynonym::query()->where('source', 'esco')->firstOrFail();
        $alias->update(['active' => false]);
        $profession = $alias->profession()->firstOrFail();
        $labels = json_decode($profession->labels, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, ReferenceEntry::query()->where('kind', 'professions')->whereRelation('sourceRecords', 'source', 'esco')
            ->whereNull('description_labels->ru')->count());
        $skillConcepts = ReferenceSourceRecord::query()->where('source', 'esco')
            ->whereIn('uri', [
                'http://data.europa.eu/esco/isced-f/0113', 'http://data.europa.eu/esco/isced-f/0721',
                'http://data.europa.eu/esco/isced-f/999', 'http://data.europa.eu/esco/skill/8fa510d0-a8a6-4932-a361-00f8442cfe23',
            ])->with('reference')->get()->keyBy(fn ($source): string => basename($source->uri));
        $this->assertCount(4, $skillConcepts);
        $training = $skillConcepts['0113']->reference;
        $teacherLabels = json_decode($training->labels, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Mokytojų rengimas be dalyko specializacijos', $teacherLabels['lt']);
        $this->assertSame('editorial', $skillConcepts['0113']->metadata['translation_sources']['lt']);
        $this->assertSame('Nežinoma siauroji švietimo sritis', json_decode($skillConcepts['999']->reference->labels, true, flags: JSON_THROW_ON_ERROR)['lt']);
        $processing = json_decode($skillConcepts['0721']->reference->description_labels, true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('0722 Materials', $processing['en']);
        $this->assertStringContainsString('Food processing', $processing['en']);
        $this->assertSame('editorial', $skillConcepts['0721']->metadata['description_sources']['en']);
        $this->assertSame('„Wireshark“', json_decode($skillConcepts['8fa510d0-a8a6-4932-a361-00f8442cfe23']->reference->labels, true, flags: JSON_THROW_ON_ERROR)['lt']);
        $teacherLabels['lt'] = 'Redaktoriaus patikslintas mokytojų rengimas';
        $training->forceFill(['labels' => json_encode($teacherLabels, JSON_THROW_ON_ERROR)])->save();
        $notes = json_decode($profession->description_labels, true, flags: JSON_THROW_ON_ERROR);
        $this->assertMatchesRegularExpression('/[А-ЯЁ]/u', $notes['ru']);
        $notes['ru'] = 'Опубликованное описание редакции.';
        $profession->forceFill(['description_labels' => json_encode($notes, JSON_THROW_ON_ERROR)]);
        $labels['de'] = 'Geprüfte redaktionelle Berufsbezeichnung';
        $profession->forceFill(['labels' => json_encode($labels, JSON_THROW_ON_ERROR)])->save();
        $this->seed(ProfessionalTaxonomySeeder::class);
        $this->assertSame($id, $this->entry('professions', '251203')->id);
        $this->assertSame($summary['counts']['relationships'], OccupationReferenceLink::query()->count());
        $this->assertSame($summary['counts']['synonyms'], OccupationSynonym::query()->count());
        $this->assertFalse($skill->refresh()->enabled);
        $this->assertFalse($alias->refresh()->active);
        $this->assertSame($labels, json_decode($profession->refresh()->labels, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame($notes, json_decode($profession->description_labels, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame($teacherLabels, json_decode($training->refresh()->labels, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame('editor', $skillConcepts['0113']->refresh()->metadata['translation_sources']['lt']);
        Sanctum::actingAs($this->admin());
        $this->app->setLocale('ru');
        $this->getJson('/api/v1/admin/taxonomy/entries/'.$profession->id, ['Accept-Language' => 'ru'])->assertOk()
            ->assertJsonPath('data.sources.0.description_source', 'editor')
            ->assertJsonPath('data.sources.0.label_source', 'editorial');
        $this->assertSame(1, OccupationImport::query()->count());
        $this->artisan('taxonomy:relationships', ['--json' => true])->assertSuccessful();
        $this->artisan('taxonomy:translations', ['--json' => true])->assertSuccessful();
        $this->entry('professions', 'backend-developer')->forceFill(['labels' => '{"en":"Edited"}'])->save();
        $this->artisan('taxonomy:translations', ['--json' => true])->assertFailed();
    }

    public function test_admin_tree_is_lazy_authorized_and_links_problems_to_records(): void
    {
        $tree = '/api/v1/admin/taxonomy/tree';
        $quality = '/api/v1/admin/taxonomy/quality';
        $this->getJson($tree)->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson($tree)->assertForbidden();
        $this->getJson($quality)->assertForbidden();
        $this->seed(ProfessionalTaxonomySeeder::class);
        Sanctum::actingAs($this->admin());
        $this->getJson($tree.'?issue=untrusted')->assertUnprocessable();
        $this->getJson($tree.'?per_page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 106)->assertJsonMissingPath('data.0.children');
        $category = $this->entry('categories', 'software-development');
        $branch = $this->entry('subcategories', 'software-development--backend-development');
        $backend = $this->entry('professions', 'backend-developer');
        $this->getJson($tree.'?q=software-development&per_page=50')->assertOk()->assertJsonFragment([
            'id' => $category->native_id, 'registry_id' => $category->id, 'branches_count' => 32, 'coverage' => 100,
        ]);
        $this->getJson($tree.'?locale=en&parent_id='.$category->id)->assertOk()
            ->assertJsonPath('data.0.ancestors.0.registry_id', $category->id);
        $this->getJson($tree.'?locale=de&parent_id='.$branch->id)->assertOk()
            ->assertJsonFragment(['registry_id' => $backend->id, 'name' => 'Backend-Entwickler']);
        $this->getJson($tree.'?q=Laravel&parent_id='.$backend->id)->assertOk()
            ->assertJsonPath('data.0.kind', 'positions')->assertJsonPath('data.0.ancestors.2.registry_id', $backend->id);
        $this->getJson($quality)->assertOk()->assertJsonPath('data.counts.esco_occupations', 3039)
            ->assertJsonPath('data.problems.empty_branches', 7)->assertJsonPath('data.problems.invalid_parent', 0);
        $this->getJson($tree.'?issue=empty_branches')->assertOk()->assertJsonCount(7, 'data')
            ->assertJsonFragment(['code' => '2240'])->assertJsonPath('data.0.professions_count', 0);
        $descriptions = [];
        foreach (app(TaxonomyQuality::class)->locales() as $language) {
            if ($language !== 'fr') {
                $descriptions[$language] = 'Test '.$language;
            }
        }
        $backend->forceFill(['description_labels' => json_encode($descriptions, JSON_THROW_ON_ERROR)])->save();
        $check = $this->getJson($quality)->assertOk();
        $this->assertGreaterThan(0, $check->json('data.problems.missing_descriptions'));
        $this->assertGreaterThan(0, $check->json('data.translations.descriptions_missing'));
        $this->assertGreaterThan(3000, $check->json('data.translations.descriptions_translated'));
        $this->getJson($tree.'?issue=missing_descriptions&q=backend-developer')->assertOk()
            ->assertJsonFragment(['registry_id' => $backend->id, 'missing_description_locales' => ['fr']]);
        $backend->forceFill(['active' => false])->save();
        $this->getJson($tree.'?issue=inactive_parent&locale=lt')->assertOk()->assertJsonFragment(['code' => 'laravel-developer']);
    }

    private function entry(string $kind, string $code): ReferenceEntry
    {
        return ReferenceEntry::query()->where('kind', $kind)->where('code', $code)->firstOrFail();
    }
}
