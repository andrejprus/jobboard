<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\WriteReference;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ProfessionRelationshipTest extends TestCase
{
    use RefreshDatabase;

    private const PROFILE = '/api/v1/candidate/profile';

    private const DIRECTORY = '/api/v1/employer/candidate-search';

    private function professions(): array
    {
        $writer = app(WriteReference::class);
        $category = $writer->run('categories', null, ['name' => 'Computing']);
        $group = $writer->run('subcategories', null, ['name' => 'Software development', 'parent_id' => $category->registry_id]);
        $fields = ['parent_id' => $group->registry_id];
        $main = $writer->run('professions', null, $fields + ['name' => 'Backend developer', 'code' => 'backend-dev']);
        $other = $writer->run('professions', null, $fields + ['name' => 'UX designer', 'code' => 'ux']);
        $specialist = $writer->run('positions', null, [
            'name' => 'Laravel developer', 'parent_id' => $main->registry_id,
            'labels' => ['de' => 'Laravel-Entwickler', 'en' => 'Laravel developer'],
        ]);
        $narrower = $writer->run('professions', null, $fields + ['name' => 'Database developer', 'code' => 'db-dev']);
        $relation = ReferenceEntry::query()->findOrFail($narrower->id)->outgoingLinks()->make();
        $relation->forceFill(['kind' => OccupationLinkKind::Broader, 'reference_id' => $main->registry_id, 'enabled' => true])->save();

        return [$category, $group, $main, $other, $specialist, $narrower, $relation];
    }

    public function test_public_related_professions_preserve_direction_and_enabled_relationships(): void
    {
        [, , $main, $other, , $narrower, $relation] = $this->professions();
        $link = ReferenceEntry::query()->findOrFail($other->id)->outgoingLinks()->make();
        $link->forceFill(['kind' => OccupationLinkKind::Related, 'reference_id' => $main->registry_id, 'enabled' => true])->save();

        $endpoint = static fn ($profession): string => '/api/v1/professions/'.$profession->id.'/related?locale=en';
        $this->getJson($endpoint($main))->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $narrower->id, 'relationship' => 'narrower'])
            ->assertJsonFragment(['id' => $other->id, 'relationship' => 'related']);
        $this->getJson($endpoint($narrower))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $main->id)->assertJsonPath('data.0.relationship', 'broader');
        $relation->forceFill(['enabled' => false])->save();
        $this->getJson($endpoint($narrower))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_candidate_search_and_vacancy_matching_use_enabled_secondary_profession_branches(): void
    {
        [, , $profession] = $this->professions();
        $writer = app(WriteReference::class);
        $category = $writer->run('categories', null, ['name' => 'Industrial Design']);
        $branch = $writer->run('subcategories', null, ['name' => 'Computer-aided Design', 'parent_id' => $category->registry_id]);
        $link = ReferenceEntry::query()->findOrFail($profession->id)->outgoingLinks()->make();
        $link->forceFill(['kind' => OccupationLinkKind::Category, 'reference_id' => $branch->id, 'enabled' => true])->save();
        $candidate = $this->seeker();
        $candidate->careerProfile()->create(['data' => ['profession_code' => $profession->code]]);
        $employer = $this->employer();
        $job = JobListing::factory()->published()->for($employer->company)->create([
            'category_id' => $category->id, 'country' => null, 'city' => null,
        ]);
        $job->jobFormDetails()->create(['data' => ['subcategory_id' => $branch->id]]);
        Sanctum::actingAs($employer);

        $endpoint = '/api/v1/employer/jobs/'.$job->id.'/matches';
        $this->getJson(self::DIRECTORY.'?category_key='.$category->code)->assertOk()->assertJsonPath('data.0.id', $candidate->id);
        $this->getJson(self::DIRECTORY.'?subcategory_code='.$branch->code)->assertOk()->assertJsonPath('data.0.id', $candidate->id);
        $this->getJson($endpoint)->assertOk()->assertJsonPath('candidates.data.0.id', $candidate->id)
            ->assertJsonPath('candidates.data.0.matching.criteria.occupation.score', 1);

        $link->forceFill(['enabled' => false])->save();
        $this->getJson(self::DIRECTORY.'?category_key='.$category->code)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($endpoint)->assertOk()->assertJsonCount(0, 'candidates.data');
    }

    public function test_recommendations_order_an_exact_specialization_above_a_broad_role_and_use_only_enabled_related_paths(): void
    {
        Sanctum::actingAs($this->admin());
        [$category, $group, $main, $other, $role] = $this->professions();
        $contact = ReferenceEntry::query()->findOrFail($other->id)->outgoingLinks()->make();
        $contact->forceFill(['kind' => OccupationLinkKind::Related, 'reference_id' => $main->registry_id, 'enabled' => true])->save();
        $company = $this->employer()->company;
        $jobs = [];
        foreach ([[$main, $role], [$main, null], [$other, null]] as $i => [$choice, $specialty]) {
            $job = JobListing::factory()->published()->for($company)->create([
                'category_id' => $category->id, 'country' => null, 'city' => null, 'published_at' => now()->subDays(6 - $i),
            ]);
            $job->jobFormDetails()->updateOrCreate([], ['data' => [
                'profession_id' => $choice->id, 'specialization_id' => $specialty?->id, 'subcategory_id' => $group->id,
            ]]);
            $jobs[] = $job->id;
        }
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $url = '/api/v1/candidate/recommendations';
        $this->patchJson(self::PROFILE, ['profession_code' => $main->code, 'specialization_id' => $role->id])->assertOk();
        $this->assertSame($jobs, $this->getJson($url)->assertOk()->json('data.*.id'));
        $contact->forceFill(['enabled' => false])->save();
        ReferenceEntry::query()->whereKey($role->id)->update(['active' => false]);
        $this->assertSame([$jobs[1], $jobs[0], $jobs[2]], $this->getJson($url)->assertOk()->json('data.*.id'));
        $this->patchJson(self::PROFILE, ['profession_code' => null, 'subcategory_code' => null, 'category_key' => null])->assertOk();
        $this->patchJson('/api/v1/candidate/preferences', ['desired_profession_codes' => [$main->code]])->assertOk();
        $this->assertSame([$jobs[1], $jobs[0]], $this->getJson($url)->assertOk()->json('data.*.id'));
        $contact->forceFill(['enabled' => true])->save();
        $this->assertSame([$jobs[1], $jobs[0], $jobs[2]], $this->getJson($url)->assertOk()->json('data.*.id'));
    }

    public function test_profile_work_saved_search_and_matches_share_a_validated_specialization(): void
    {
        Sanctum::actingAs($this->admin());
        [$category, $group, $main, $other, $role] = $this->professions();
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $fields = ['profession_code' => $main->code, 'specialization_id' => $role->id];
        $this->patchJson(self::PROFILE, ['specialization_id' => $role->id])->assertUnprocessable()->assertJsonValidationErrors('specialization_id');
        $this->patchJson(self::PROFILE, $fields + ['specialization' => 'Designing async queues'])
            ->assertOk()->assertJsonPath('data.profile.specialization_id', $role->id);
        $this->assertTrue($candidate->careerProfile()->sole()->visibleOccupations()->whereKey($role->id)->exists());
        $this->patchJson(self::PROFILE, ['profession_code' => $other->code] + $fields)->assertUnprocessable()->assertJsonValidationErrors('specialization_id');
        $work = ['job_title' => 'API engineer', 'company_name' => 'Studio', 'start_date' => '2025-01-01'];
        $id = $this->postJson(self::PROFILE.'/entries', ['type' => 'work', 'data' => $work + $fields])
            ->assertCreated()->assertJsonPath('data.details.specialization_id', $role->id)->json('data.id');
        $this->getJson(self::PROFILE.'/entries?type=work', ['Accept-Language' => 'de'])->assertOk()
            ->assertJsonPath('data.0.catalog_labels.specialization_id', 'Laravel-Entwickler');
        $this->patchJson(self::PROFILE.'/entries/'.$id, ['data' => ['specialization_id' => $main->id]])->assertUnprocessable();

        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $this->getJson(self::DIRECTORY.'?'.http_build_query($fields), ['Accept-Language' => 'de'])->assertOk()
            ->assertJsonPath('data.0.profile.specialization_label', 'Laravel-Entwickler')
            ->assertJsonPath('data.0.id', $candidate->id);
        $this->getJson(self::DIRECTORY.'?profession_code=ux&specialization_id='.$role->id)->assertUnprocessable();
        $this->postJson('/api/v1/employer/saved-searches', ['name' => 'Laravel', 'filters' => $fields])->assertCreated()
            ->assertJsonPath('data.filters.specialization_id', $role->id);
        $job = JobListing::factory()->for($employer->company)->published()->create(['category_id' => $category->id, 'country' => null, 'city' => null]);
        $job->jobFormDetails()->updateOrCreate([], ['data' => ['profession_id' => $main->id, 'subcategory_id' => $group->id, 'specialization_id' => $role->id]]);
        $this->getJson('/api/v1/employer/jobs/'.$job->id.'/matches')->assertOk()
            ->assertJsonPath('candidates.data.0.matching.criteria.specialization.score', 1);
        Sanctum::actingAs($candidate);
        $this->patchJson(self::PROFILE.'/entries/'.$id, ['data' => ['profession_code' => $other->code]])
            ->assertOk()->assertJsonPath('data.details.specialization_id', null);
        $this->patchJson(self::PROFILE, ['profession_code' => $other->code])
            ->assertOk()->assertJsonPath('data.profile.specialization_id', null)
            ->assertJsonPath('data.profile.specialization', 'Designing async queues');
        $this->assertFalse($candidate->careerProfile()->sole()->visibleOccupations()->whereKey($role->id)->exists());
        $this->patchJson(self::PROFILE, ['profession_code' => $main->code])->assertOk();
        Sanctum::actingAs($employer);
        $this->getJson(self::DIRECTORY.'?'.http_build_query($fields))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_edited_relationships_hide_stale_specializations_and_refuse_new_assignments(): void
    {
        Sanctum::actingAs($this->admin());
        [, , $main, , $role, $narrower, $relation] = $this->professions();
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->patchJson(self::PROFILE, ['profession_code' => $main->code])->assertOk();
        $this->patchJson(self::PROFILE, ['specialization_id' => (string) $narrower->id])
            ->assertOk()->assertJsonPath('data.profile.specialization_id', $narrower->id);
        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $this->getJson(self::DIRECTORY.'?profession_code='.$narrower->code)->assertOk()
            ->assertJsonPath('data.0.profile.specialization_label', $narrower->name);
        $relation->enabled = false;
        $relation->save();
        $this->getJson(self::DIRECTORY.'?profession_code='.$narrower->code)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::DIRECTORY.'?profession_code='.$main->code)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.profile.specialization_label');
        Sanctum::actingAs($candidate);
        $this->patchJson(self::PROFILE, ['specialization_id' => $role->id])->assertOk();
        $this->patchJson(self::PROFILE, ['specialization_id' => $narrower->id])->assertUnprocessable();
        ReferenceEntry::query()->whereKey($role->id)->update(['active' => false]);
        $this->patchJson(self::PROFILE, ['headline' => 'Web systems'])->assertOk();
        Sanctum::actingAs($employer);
        $this->getJson(self::DIRECTORY.'?profession_code='.$main->code)->assertOk()->assertJsonMissingPath('data.0.profile.specialization_label');
    }
}
