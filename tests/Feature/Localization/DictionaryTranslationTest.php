<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Models\Localization\TranslationVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DictionaryTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace/dictionaries';

    public function test_dictionary_draft_review_and_publication_keep_existing_record_and_locale_values(): void
    {
        $this->actingAs($this->admin());
        $id = $this->postJson('/api/v1/admin/references/industries', [
            'code' => 'renewable-testing', 'name' => 'Renewable testing', 'description' => 'Review of renewable systems',
            'labels' => ['de' => 'Prüfung erneuerbarer Systeme'], 'description_labels' => ['lt' => 'Ankstesnis aprašas'],
        ])->assertCreated()->json('data.id');

        $this->getJson(self::API)->assertOk()->assertJsonFragment(['id' => 'industries', 'fields' => ['name', 'description']]);
        $listing = self::API.'/industries?locale=lt&q=renewable-testing';
        $this->getJson($listing)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.fields.name.status', 'missing');
        $path = self::API.'/industries/'.$id.'/name';
        $public = '/api/v1/public/references/industries?q=renewable-testing';
        $this->putJson($path, ['locale' => 'lt', 'text' => '<b>Žyma</b>', 'expected_revision' => 0])->assertUnprocessable();
        $this->putJson($path, ['locale' => 'lt', 'text' => 'Atsinaujinančių sistemų bandymai', 'expected_revision' => 0])
            ->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.status', 'draft');
        $this->putJson($path, ['locale' => 'lt', 'text' => 'Kitas vertimas', 'expected_revision' => 0])->assertConflict();
        $draftRead = $this->getJson($public.'&locale=lt')->assertOk();
        $draftRead->assertJsonPath('data.0.name', 'Renewable testing');
        $etag = $draftRead->headers->get('ETag');
        $this->postJson($path.'/publish', ['locale' => 'lt', 'expected_revision' => 1])->assertConflict();
        $this->advance($path);
        $response = $this->getJson($public.'&locale=lt', ['If-None-Match' => $etag])->assertOk();
        $response->assertJsonPath('data.0.name', 'Atsinaujinančių sistemų bandymai')->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.code', 'renewable-testing')->assertJsonPath('data.0.description', 'Ankstesnis aprašas');
        $this->getJson($public.'&locale=de')->assertOk()->assertJsonPath('data.0.name', 'Prüfung erneuerbarer Systeme');
        $this->getJson($path.'/history?locale=lt')->assertOk()->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.status', 'published')->assertJsonPath('data.0.revision', 4);
        $this->postJson($path.'/restore', ['locale' => 'lt', 'expected_revision' => 4, 'restore_revision' => 1])
            ->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertDatabaseCount(TranslationVersion::class, 0);
    }

    public function test_scope_and_current_published_value_are_checked_in_each_operation(): void
    {
        $this->getJson(self::API)->assertUnauthorized();
        $owner = $this->admin();
        $this->actingAs($owner);
        $id = $this->postJson('/api/v1/admin/references/industries', [
            'code' => 'current-dictionary', 'name' => 'Current reference', 'description' => 'Original',
        ])->assertCreated()->json('data.id');
        $translator = $this->admin(AdminLevel::Translator);
        $this->putJson('/api/v1/admin/translation-grants/'.$translator->id, ['locales' => ['lt'], 'domains' => ['dictionaries']])->assertOk();
        $path = self::API.'/industries/'.$id.'/description';
        $this->actingAs($translator);
        $this->getJson(self::API)->assertOk()->assertJsonCount(1, 'data.locales');
        $this->getJson($path.'/history?locale=en')->assertForbidden();
        $this->putJson($path, ['locale' => 'lt', 'text' => 'Naujas aprašas', 'expected_revision' => 0])->assertOk();
        $this->postJson($path.'/approve', ['locale' => 'lt', 'expected_revision' => 1])->assertForbidden();
        $this->actingAs($owner)->patchJson('/api/v1/admin/references/industries/'.$id, ['description_labels' => ['lt' => 'Lygiagretus pakeitimas']])->assertOk();
        $this->postJson($path.'/review', ['locale' => 'lt', 'expected_revision' => 1])->assertConflict();
        $this->getJson(self::API.'/industries?locale=lt&q=current-dictionary')->assertOk()->assertJsonPath('data.0.fields.description.status', 'outdated');
        $this->getJson(self::API.'/application_statuses?locale=lt')->assertNotFound();
    }

    public function test_geography_keeps_tree_and_search_in_sync_after_publication(): void
    {
        $region = $this->geographicRegion('LT', 'LT-TMS', 'Inherited region');
        $city = $this->geographicCity($region, 'Inherited town');
        $city->forceFill(['description' => 'Built next to a river'])->save();
        $this->actingAs($this->admin());
        $path = self::API.'/cities/'.$city->id.'/name';
        $this->getJson(self::API.'/cities?locale=lt&q=Inherited%20town')->assertOk()
            ->assertJsonPath('data.0.parent_id', $region->id)->assertJsonPath('data.0.parent_kind', 'regions');
        $this->putJson($path, ['locale' => 'lt', 'text' => 'Paveldėtas miestelis', 'expected_revision' => 0])->assertOk();
        $this->advance($path);
        $descriptionPath = self::API.'/cities/'.$city->id.'/description';
        $this->putJson($descriptionPath, ['locale' => 'lt', 'text' => 'Įsikūręs prie upės', 'expected_revision' => 0])->assertOk();
        $this->advance($descriptionPath);
        $this->getJson('/api/v1/public/references/cities?locale=lt&ids[]='.$city->id)->assertOk()
            ->assertJsonPath('data.0.name', 'Paveldėtas miestelis')->assertJsonPath('data.0.parent_id', $region->id)
            ->assertJsonPath('data.0.description', 'Įsikūręs prie upės');
        $this->getJson('/api/v1/public/cities/'.$city->id.'?locale=lt')->assertOk()
            ->assertJsonPath('data.description', 'Įsikūręs prie upės');
        $this->getJson('/api/v1/public/locations/search?kind=city&locale=lt&q='.rawurlencode('Paveldėtas miestelis'))
            ->assertOk()->assertJsonPath('data.0.id', $city->id);
        $this->getJson(self::API.'/cities?locale=lt&q=paveldetas%20miestelis')->assertOk()->assertJsonPath('data.0.id', $city->id);
        $this->getJson(self::API.'/cities?locale=lt&q=city-'.$city->id)->assertOk()->assertJsonPath('data.0.id', $city->id);
        $current = $city->fresh();
        $this->assertSame($city->name, $current->name);
        $this->assertSame($city->description, $current->description);
        $this->assertSame($city->slug, $current->slug);
        $this->assertSame($city->country_id, $current->country_id);
        $this->assertSame($city->region_id, $current->region_id);
        $this->assertNotSame($city->search_aliases, $current->search_aliases);
    }

    private function advance(string $path): void
    {
        foreach (['review', 'approve', 'publish'] as $index => $operation) {
            $this->postJson($path.'/'.$operation, ['locale' => 'lt', 'expected_revision' => $index + 1])->assertOk();
        }
    }
}
