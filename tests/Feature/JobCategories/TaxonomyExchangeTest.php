<?php

namespace Tests\Feature\JobCategories;

use App\Models\JobCategories\OccupationImport;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\OccupationRelease;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Settings\EscoDataset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class TaxonomyExchangeTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/taxonomy/';

    public function test_export_is_a_bounded_stream_of_catalog_data_only_with_traceable_links_and_labels(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Desktop software']);
        $role = $catalog->write('professions', null, ['parent_id' => $category->registry_id,
            'name' => 'Product designer', 'labels' => ['de' => 'Produktdesigner', 'ru' => 'Дизайнер продукта']]);
        $entry = ReferenceEntry::query()->findOrFail($role->id);
        $entry->synonyms()->create(['locale' => 'de', 'name' => 'Produktgestalter', 'kind' => 'alternative', 'source' => 'editor']);
        $entry->outgoingLinks()->save((new OccupationReferenceLink)->forceFill([
            'reference_id' => $category->registry_id, 'kind' => 'category', 'enabled' => false,
        ]));
        $url = self::API.'export?kind=professions';
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->getJson(self::API.'export?kind=companies')->assertUnprocessable();
        $response = $this->get($url)->assertOk()->assertDownload('jobboard-taxonomy.ndjson')
            ->assertHeader('Content-Type', 'application/x-ndjson');
        $lines = explode("\n", rtrim($response->streamedContent()));
        $this->assertCount(1, $lines);
        $row = json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($role->id, $row['id']);
        $this->assertSame($category->registry_id, $row['parent_id']);
        $this->assertSame('Дизайнер продукта', $row['labels']['ru']);
        $this->assertSame('Produktgestalter', $row['aliases'][0]['name']);
        $this->assertFalse($row['links'][0]['enabled']);
        $this->assertArrayNotHasKey('search_terms', $row);
        $this->assertArrayNotHasKey('user_id', $row);
    }

    public function test_preview_does_not_write_and_only_the_verified_server_package_can_be_applied(): void
    {
        $url = self::API.'release';
        $apply = self::API.'import';
        Sanctum::actingAs($this->employer());
        $this->getJson($url)->assertForbidden();
        $this->postJson($apply)->assertForbidden();
        Sanctum::actingAs($this->admin());
        $expected = (new OccupationRelease)->inspect(EscoDataset::open(database_path('data/occupations')));
        $preview = $this->getJson($url)->assertOk()->assertJsonPath('data.version', $expected['version'])
            ->assertJsonPath('data.installed', false)->assertJsonPath('data.checksum', $expected['checksum'])->json('data');
        $this->assertSame(0, OccupationImport::query()->count());
        $this->assertArrayHasKey('editorial_checksum', $preview);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $preview['editorial_checksum']);
        $this->assertGreaterThan(18000, $expected['editorial']['labels']);
        $this->assertGreaterThan(14579, $expected['editorial']['descriptions']);
        $this->assertGreaterThan(0, $expected['editorial']['corrections']);
        $input = ['checksum' => $preview['checksum'], 'editorial_checksum' => $preview['editorial_checksum']];
        $this->postJson($apply, [...$input, 'editorial_checksum' => str_repeat('0', 64)])->assertConflict();
        $this->postJson($apply, [...$input, 'editorial_checksum' => 'bad'])
            ->assertJsonValidationErrors('editorial_checksum')
            ->assertJsonPath('errors.editorial_checksum.0', __('translations.errors.import_invalid'));
        $this->postJson($apply, ['checksum' => str_repeat('0', 64)])->assertConflict();
        $this->postJson($apply, [...$input, 'source' => '/tmp'])->assertJsonValidationErrors('source');
        $this->assertSame(0, OccupationImport::query()->count());
        $this->postJson($apply, $input)->assertOk()->assertJsonPath('data.installed', true);
        $this->getJson($url)->assertOk()->assertJsonPath('data.installed', true);
        $this->postJson($apply, $input)->assertOk()->assertJsonPath('data.installed', true);
        $import = OccupationImport::query()->sole();
        $statistics = $import->statistics;
        $this->assertSame($preview['editorial_checksum'], $statistics['editorial']['checksum']);
        unset($statistics['editorial']);
        $import->update(['statistics' => $statistics]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.installed', false);
        // Existing clients may still send only the official checksum.
        $this->postJson($apply, ['checksum' => $preview['checksum']])->assertOk()->assertJsonPath('data.installed', true);
        $this->assertSame($preview['editorial_checksum'], $import->refresh()->statistics['editorial']['checksum']);
        $this->assertSame(1, OccupationImport::query()->count());
        $this->assertSame($expected['concepts']['professions'], ReferenceEntry::query()->where('kind', 'professions')
            ->whereHas('sourceRecords', fn ($query) => $query->where('source', 'esco'))->count());
    }
}
