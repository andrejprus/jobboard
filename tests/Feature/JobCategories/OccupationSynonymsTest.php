<?php

namespace Tests\Feature\JobCategories;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OccupationSynonymsTest extends TestCase
{
    use RefreshDatabase;

    private const PREFIX = '/api/v1/admin/taxonomy/entries/';

    private function role(string $name): int
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => $name.' division']);

        return $catalog->write('professions', null, ['name' => $name, 'parent_id' => $category->registry_id])->id;
    }

    public function test_admin_alias_crud_is_localized_scoped_and_invalidates_search_without_a_rebuild(): void
    {
        $id = $this->role('Infrastructure developer');
        $url = self::PREFIX.$id.'/aliases';
        $input = ['locale' => 'en', 'name' => 'Cloud integrator', 'kind' => 'alternative', 'active' => true];
        $search = '/api/v1/professions/search?locale=en&q=cloud%20integrator';

        $this->getJson($search)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url)->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson($url)->assertForbidden();
        $this->postJson($url, $input)->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->postJson($url, [...$input, 'locale' => 'not-enabled'])->assertUnprocessable();
        $this->postJson($url, [...$input, 'name' => 'Infrastructure developer'])->assertJsonValidationErrors('name');
        $this->postJson($url, [...$input, 'name' => '+++'])->assertJsonValidationErrors('name');
        $this->postJson($url, [...$input, 'source' => 'esco'])->assertJsonValidationErrors('source');
        $saved = $this->postJson($url, $input)->assertCreated()->assertJsonPath('data.source', 'editor')->json('data');
        $this->postJson($url, [...$input, 'name' => 'CLOUD  Integrator'])->assertJsonValidationErrors('name');
        $this->getJson($search)->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson($url.'?locale=en&page=1&per_page=1')->assertOk()->assertJsonPath('data.0.name', $input['name'])
            ->assertJsonPath('meta.total', 1);
        $this->getJson($url.'?locale=lt')->assertOk()->assertJsonCount(0, 'data');
        $patch = [...$input, 'revision' => $saved['revision'], 'active' => false];
        $this->patchJson(self::PREFIX.$this->role('Systems analyst').'/aliases/'.$saved['id'], $patch)->assertNotFound();
        $updated = $this->patchJson($url.'/'.$saved['id'], $patch)->assertOk()->assertJsonPath('data.active', false)->json('data');
        $this->getJson($search)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($url.'/'.$saved['id'], $patch)->assertConflict();
        $this->patchJson($url.'/'.$saved['id'], [...$input, 'revision' => $updated['revision'], 'name' => 'Cloud specialist'])
            ->assertOk()->assertJsonPath('data.name', 'Cloud specialist');
        $this->getJson($search)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/professions/search?q=cloud%20specialist')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->assertSame(1, OccupationSynonym::query()->count());
    }

    public function test_a_related_occupation_appears_in_both_profiles_without_shadowing_or_self_reference(): void
    {
        $one = $this->role('Financial auditor');
        $two = $this->role('Internal auditor');
        $path = static fn (int $id): string => '/api/v1/admin/references/professions/'.$id.'/links/related';
        $related = static fn (int $id): string => '/api/v1/professions/'.$id.'/related';
        $link = static fn (int $id): array => ['revision' => hash('sha256', ''), 'reference_ids' => [$id]];
        Sanctum::actingAs($this->admin());
        $this->patchJson($path($one), $link($one))->assertUnprocessable();
        $revision = $this->patchJson($path($one), $link($two))->assertOk()->json('data.revision');
        $this->getJson($related($one))->assertOk()->assertJsonPath('data.0.id', $two);
        $this->getJson($related($two))->assertOk()->assertJsonPath('data.0.id', $one);
        $this->patchJson($path($two), $link($one))->assertUnprocessable();
        $this->patchJson($path($one), ['revision' => $revision, 'reference_ids' => []])->assertOk();
        $this->getJson($related($two))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($related($one))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_imported_terms_can_be_hidden_without_rewriting_their_identity(): void
    {
        Sanctum::actingAs($this->admin());
        $role = ReferenceEntry::query()->findOrFail($this->role('Office manager'));
        $source = $role->synonyms()->create([
            'locale' => 'en', 'name' => 'Office supervisor', 'source' => 'esco',
            'active' => true, 'kind' => OccupationAliasKind::Alternative,
        ]);
        $path = self::PREFIX.$role->id.'/aliases';
        $term = $this->getJson($path.'?locale=en')->assertOk()->json('data.0');
        $input = ['locale' => 'en', 'name' => $term['name'], 'active' => false, 'revision' => $term['revision'], 'kind' => 'historical'];
        $this->patchJson($path.'/'.$source->id, [...$input, 'name' => 'Different role'])->assertJsonValidationErrors('name');
        $this->patchJson($path.'/'.$source->id, $input)->assertOk()->assertJsonPath('data.source', 'esco');
        $this->assertFalse($source->refresh()->active);
        $this->assertSame(OccupationAliasKind::Historical, $source->kind);
        $this->postJson(self::PREFIX.$role->parent_id.'/aliases', array_diff_key($input, ['revision' => true]))->assertNotFound();
    }
}
