<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\LpkDataset;
use Collator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LpkSearchTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/references/';

    private function install(): LpkDataset
    {
        $dataset = LpkDataset::read(LpkDataset::locales());
        app(ImportLpkCatalog::class)->run($dataset);

        return $dataset;
    }

    private function code(string $code): ReferenceEntry
    {
        return ReferenceEntry::query()->fromLpk()->where('code', $code)->sole();
    }

    public function test_bounded_search_returns_the_path_code_original_synonym_and_transliteration(): void
    {
        $this->install();
        $branch = $this->code('2512');
        $root = $this->code('technology');
        $title = $this->code('251203');
        $endpoint = self::API.'professions?locale=lt&catalog=1&per_page=10&q=';
        foreach (['251203', '251 203', 'programines    irangos kurejas', 'programuotojas', 'Разработчик ПО', 'razrabotchik', 'PROGRAMMIST', 'Software developer'] as $term) {
            $result = $this->getJson($endpoint.urlencode($term))->assertOk();
            $this->assertLessThanOrEqual(10, count($result->json('data')));
            $row = collect($result->json('data'))->firstWhere('id', $title->id);
            $this->assertNotNull($row, $term);
            $this->assertSame('251203', $row['code']);
            $this->assertSame('Programinės įrangos kūrėjas', $row['name']);
            $this->assertSame($root->native_id, $row['category_id']);
            $this->assertSame('technology', $row['category_key']);
            $this->assertSame($branch->id, $row['subcategory_id']);
            $this->assertSame('2512', $row['subcategory_code']);
            $this->assertArrayNotHasKey('labels', $row);
            $this->assertArrayNotHasKey('search_terms', $row);
        }
        $this->getJson($endpoint.'011001')->assertOk()->assertJsonPath('data.0.code', '011001')->assertJsonPath('data.0.subcategory_code', '0110');
        $this->getJson(self::API.'subcategories?locale=en&q=0110')->assertOk()->assertJsonPath('data.0.code', '0110');
        $this->getJson(self::API.'professions?codes[]=251901&locale=en')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.subcategory_code', '2519');
        $this->getJson(self::API.'professions?parent_id='.$this->code('2240')->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'professions?parent_id='.$branch->id.'&q=251901')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'professions?per_page=2608')->assertUnprocessable();
    }

    public function test_categories_and_every_subcategory_are_ordered_by_the_selected_locale_across_pages(): void
    {
        $dataset = $this->install();
        foreach (array_keys($dataset->rows['categories']['technology']['labels']) as $locale) {
            $this->travel(2)->minutes();
            $collator = new Collator($locale);
            foreach (['categories', 'subcategories'] as $kind) {
                $expected = array_values($dataset->rows[$kind]);
                usort($expected, static fn ($a, $b) => $collator->compare($a['labels'][$locale], $b['labels'][$locale]) ?: strcmp($a['code'], $b['code']));
                $rows = [];
                for ($page = 1; $page <= ceil(count($expected) / 50); $page++) {
                    $result = $this->getJson(self::API.$kind.'?per_page=50&catalog=1&page='.$page.'&locale='.$locale)->assertOk();
                    $this->assertSame(count($expected), $result->json('meta.total'));
                    array_push($rows, ...$result->json('data'));
                }
                $this->assertSame(array_column($expected, 'code'), array_column($rows, 'code'), $locale.' '.$kind);
            }
            $selection = $this->getJson(self::API.'professions?locale='.$locale.'&q=251203')->assertOk();
            $this->assertSame($dataset->rows['professions']['251203']['labels'][$locale], $selection->json('data.0.name'));
        }
    }

    public function test_editor_preserves_other_translations_invalidates_public_cache_and_cannot_reparent_or_mutate_a_source_term(): void
    {
        $this->install();
        $title = $this->code('251203');
        $category = $this->code('technology');
        $endpoint = self::API.'professions?q=251203&locale=ru';
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.0.id', $title->id);
        $admin = '/api/v1/admin/references/professions/'.$title->id;
        $this->patchJson($admin, ['active' => false])->assertUnauthorized();
        Sanctum::actingAs($this->seeker());
        $this->patchJson($admin, ['active' => false])->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->patchJson($admin, ['labels' => ['ru' => 'Инженер по разработке ПО']])->assertOk()->assertJsonPath('data.labels.en', 'Software developer');
        $this->getJson($endpoint)->assertOk()->assertJsonPath('data.0.name', 'Инженер по разработке ПО');
        $this->getJson('/api/v1/admin/references/categories?q=technology&locale=en')->assertOk()->assertJsonPath('data.0.lpk', true);
        $this->getJson('/api/v1/admin/references/professions?q=251203&locale=en')->assertOk()->assertJsonPath('data.0.parent_name', 'Software developers');
        $this->patchJson($admin, ['name' => 'Other'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson($admin, ['labels' => ['lt' => 'Other']])->assertUnprocessable()->assertJsonValidationErrors('labels.lt');
        $this->patchJson($admin, ['parent_id' => $this->code('2519')->id])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->postJson('/api/v1/admin/references/subcategories', ['name' => 'Nested', 'parent_id' => $title->parent_id])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->postJson('/api/v1/admin/references/subcategories', ['name' => 'Floating'])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/references/categories/'.$category->native_id, ['active' => false])->assertOk();
        $this->getJson($endpoint)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/references/professions?q=251203&locale=ru')->assertOk()->assertJsonPath('data.0.id', $title->id)
            ->assertJsonPath('data.0.lpk', true)->assertJsonMissingPath('data.0.missing_locales.0.code');
        $this->assertSame($title->parent_id, $title->refresh()->parent_id);
    }

    public function test_queries_and_payload_stay_bounded_and_cache_repeats_are_cheaper(): void
    {
        $this->install();
        DB::enableQueryLog();
        try {
            $counts = [];
            foreach ([1, 20, 20] as $limit) {
                DB::flushQueryLog();
                $response = $this->getJson(self::API.'professions?catalog=1&locale=en&per_page='.$limit)->assertOk()->assertJsonCount($limit, 'data');
                $this->assertLessThan(22000, strlen($response->getContent()));
                $counts[] = count(DB::getQueryLog());
            }
            $this->assertLessThanOrEqual($counts[0] + 1, $counts[1]);
            $this->assertLessThan($counts[1], $counts[2]);
        } finally {
            DB::disableQueryLog();
        }
    }
}
