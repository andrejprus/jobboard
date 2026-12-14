<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\WriteReference;
use App\Filters\JobCategories\OccupationSearch;
use App\Models\JobCategories\OccupationMerge;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\ResumeAlert;
use App\Models\Resumes\ResumeVersion;
use App\Models\SavedSearches\SavedSearch;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ProfessionMergeTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/taxonomy/entries/';

    private function pair(): array
    {
        $writer = app(WriteReference::class);
        $category = $writer->run('categories', null, ['name' => 'Computing']);
        $group = $writer->run('subcategories', null, ['name' => 'Cloud storage', 'parent_id' => $category->registry_id]);
        $fields = ['name' => 'Storage engineer', 'parent_id' => $group->registry_id];
        $main = $writer->run('professions', null, $fields + [
            'code' => 'storage-engineer', 'labels' => ['de' => 'Speichertechniker', 'en' => 'Storage engineer'],
        ]);
        $duplicate = $writer->run('professions', null, $fields + [
            'description_labels' => ['en' => 'Plan capacity and maintain storage systems.'],
            'code' => 'storage-engineer-copy', 'labels' => ['en' => 'Storage engineer', 'de' => 'Speicheringenieur', 'fr' => 'Ingénieur stockage'],
        ]);
        $other = $writer->run('professions', null, ['name' => 'Cloud support agent', 'parent_id' => $group->registry_id]);

        return [$category, $group, $main, $duplicate, $other];
    }

    public function test_confirmed_merge_archives_duplicate_and_preserves_jobs_profiles_searches_and_localized_aliases(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        [$category, $branch, $main, $duplicate, $other] = $this->pair();
        $job = JobListing::factory()->published()->create(['category_id' => $category->id]);
        $form = $job->jobFormDetails()->create(['data' => ['subcategory_id' => $branch->id, 'profession_id' => $duplicate->id, 'title' => 'Cloud lead']]);
        $candidate = $this->seeker();
        $profile = $candidate->careerProfile()->updateOrCreate([], ['data' => ['profession_code' => $duplicate->code,
            'additional_profession_codes' => [$main->code, $other->code],
            'job_preferences' => ['desired_profession_codes' => [$duplicate->code, $main->code]],
        ]]);
        $alert = ResumeAlert::factory()->create(['search_criteria' => ['profession_code' => $duplicate->code, 'search' => 'Storage']]);
        $search = SavedSearch::factory()->create(['filters' => ['profession_ids' => [$main->id, $duplicate->id], 'search' => 'Linux']]);
        $source = ReferenceEntry::query()->findOrFail($duplicate->id);
        $source->synonyms()->create(['name' => 'Storage platform engineer', 'kind' => 'alternative', 'locale' => 'en', 'source' => 'editor']);
        $url = self::API.$duplicate->id.'/merge';
        Sanctum::actingAs($candidate);
        $this->getJson($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();
        Sanctum::actingAs($admin);
        $plan = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data.targets')
            ->assertJsonPath('data.targets.0.id', $main->id)->assertJsonPath('data.blocked', false)->json('data');
        $values = ['target_id' => $main->id, 'revision' => $plan['revision'], 'confirmed' => true];
        $this->postJson($url, ['confirmed' => false] + $values)->assertJsonValidationErrors('confirmed');
        $this->postJson($url, ['target_id' => $other->id] + $values)->assertUnprocessable();
        $this->postJson($url, ['revision' => str_repeat('0', 64)] + $values)->assertConflict();
        $this->assertSame($duplicate->id, $form->refresh()->profession_id);
        $this->postJson($url, $values)->assertOk()->assertJsonPath('data.canonical_id', $main->id);
        $this->postJson($url, $values)->assertOk()->assertJsonPath('data.canonical_id', $main->id);
        $this->assertSame(1, OccupationMerge::query()->count());
        $this->assertSame($main->id, OccupationSearch::matching('professions', $duplicate->code)->sole()->id);
        $this->assertSame(['profession_code' => $main->code, 'search' => 'Storage'], $alert->refresh()->search_criteria);
        $this->assertSame($main->id, $source->refresh()->merge->canonical_id);
        $this->assertSame('editor', ReferenceEntry::query()->findOrFail($main->id)->descriptionOrigin('en'));
        $this->assertFalse((bool) $source->active);
        $this->assertSame($main->id, $form->refresh()->profession_id);
        $this->assertSame('Cloud lead', $form->data['title']);
        $this->assertSame($main->code, $profile->refresh()->data['profession_code']);
        $this->assertSame([$other->code], $profile->data['additional_profession_codes']);
        $this->assertSame([$main->code], $profile->data['job_preferences']['desired_profession_codes']);
        $this->assertEqualsCanonicalizing([$main->id, $other->id], $profile->occupationReferences()->pluck((new ReferenceEntry)->getQualifiedKeyName())->all());
        $this->assertSame(['profession_ids' => [$main->id], 'search' => 'Linux'], $search->refresh()->filters);
        $target = ReferenceEntry::query()->findOrFail($main->id);
        $this->assertSame('Speichertechniker', ReferenceCatalog::label($target, 'de'));
        $this->assertSame('Ingénieur stockage', ReferenceCatalog::label($target, 'fr'));
        $this->assertEqualsCanonicalizing(['Storage platform engineer', 'Speicheringenieur'], $target->synonyms()->pluck('name')->all());
        $this->patchJson('/api/v1/admin/references/professions/'.$duplicate->id, ['active' => true])->assertConflict();
        $this->getJson('/api/v1/professions/search?q=Speicheringenieur')->assertOk()->assertJsonPath('data.0.id', $main->id);
    }

    public function test_unverified_origin_and_immutable_version_prevent_automatic_reassignment(): void
    {
        Sanctum::actingAs($this->admin());
        [, $branch, $main, $duplicate] = $this->pair();
        $unmanaged = app(ReferenceCatalog::class)->write('professions', null, [
            'code' => 'source-engineer', 'name' => 'Storage engineer', 'parent_id' => $branch->id,
        ]);
        $this->getJson(self::API.$unmanaged->id.'/merge')->assertNotFound();
        $url = self::API.$duplicate->id.'/merge';
        $plan = $this->getJson($url)->assertOk()->json('data');
        ResumeVersion::factory()->create(['content' => ['profession_code' => $duplicate->code]]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.blocked', true);
        $this->postJson($url, ['target_id' => $main->id, 'confirmed' => true, 'revision' => $plan['revision']])->assertConflict();
        $this->assertTrue((bool) ReferenceEntry::query()->findOrFail($duplicate->id)->active);
        $this->assertFalse(OccupationMerge::query()->exists());
    }
}
