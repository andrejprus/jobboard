<?php

namespace Tests\Feature;

use App\Models\Notifications\ResumeAlert;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResumeAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_lists_only_the_employers_alerts_newest_first(): void
    {
        $employer = $this->employer();
        $old = ResumeAlert::factory()->for($employer)->create(['name' => 'Old', 'created_at' => now()->subDay()]);
        $new = ResumeAlert::factory()->for($employer)->create(['name' => 'New', 'search_criteria' => ['skills' => [1, 2]]]);
        ResumeAlert::factory()->create(['name' => 'Someone else']);
        Sanctum::actingAs($employer);

        $this->getJson('/api/alerts')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $new->id)
            ->assertJsonPath('0.search_criteria', ['skills' => [1, 2]])
            ->assertJsonPath('1.id', $old->id);
    }

    public function test_store_creates_an_alert(): void
    {
        $employer = $this->employer();
        Sanctum::actingAs($employer);

        $this->postJson('/api/alerts', [
            'name' => 'Laravel devs',
            'keywords' => 'PHP AND Laravel',
            'search_criteria' => ['skills' => [3]],
        ])
            ->assertCreated()
            ->assertJsonPath('name', 'Laravel devs')
            ->assertJsonPath('keywords', 'PHP AND Laravel')
            ->assertJsonPath('search_criteria', ['skills' => [3]])
            ->assertJsonPath('user_id', $employer->id);

        $this->assertSame(['skills' => [3]], $employer->resumeAlerts()->first()->search_criteria);
    }

    public function test_personal_alert_can_be_linked_once_to_an_authorized_workspace_and_keeps_localized_filters(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Computing']);
        $group = $catalog->write('subcategories', null, ['name' => 'Development', 'parent_id' => $category->registry_id]);
        $role = $catalog->write('professions', null, ['name' => 'Web developer', 'labels' => ['de' => 'Webentwickler'], 'parent_id' => $group->id]);
        $other = $catalog->write('professions', null, ['name' => 'Analyst', 'parent_id' => $group->id]);
        $position = $catalog->write('positions', null, ['name' => 'PHP developer', 'parent_id' => $role->id]);
        $owner = $this->employer();
        $outsider = $this->employer();
        $de = ['Accept-Language' => 'de'];
        Sanctum::actingAs($owner);
        $criteria = ['category_key' => 'computing', 'subcategory_code' => $group->code, 'profession_code' => $role->code, 'specialization_id' => $position->id];
        $input = ['name' => 'Technical roles', 'keywords' => 'Cloud'];
        $this->postJson('/api/alerts', $input + ['search_criteria' => ['profession_code' => $other->code] + $criteria])
            ->assertUnprocessable()->assertJsonValidationErrors('search_criteria.specialization_id');
        $this->postJson('/api/alerts', $input + ['search_criteria' => ['company_id' => $outsider->company->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('search_criteria');
        $id = $this->postJson('/api/alerts', $input + ['search_criteria' => $criteria])->assertCreated()
            ->assertJsonPath('search_criteria.profession_code', $role->code)->json('id');
        $this->getJson('/api/alerts', $de)->assertOk()->assertJsonPath('0.filter_labels.2.label', 'Webentwickler');
        $url = '/api/v1/employer/saved-searches/'.$id.'/link-alert';
        $this->putJson($url)->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->putJson($url, ['company_id' => $outsider->company->id])->assertForbidden();
        Sanctum::actingAs($outsider);
        $this->putJson($url, ['company_id' => $outsider->company->id])->assertNotFound();
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/employer/saved-searches')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($url, ['company_id' => $owner->company->id], $de)->assertOk()->assertJsonPath('data.filters.search', 'Cloud')
            ->assertJsonPath('data.filters.specialization_id', $position->id)->assertJsonPath('data.filter_labels.2.label', 'Webentwickler');
        $this->putJson($url, ['company_id' => $owner->company->id])->assertOk()->assertJsonPath('data.id', $id);
        $this->getJson('/api/alerts')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/v1/employer/saved-searches', $de)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.filter_labels.2.label', 'Webentwickler');
        $this->getJson('/api/v1/employer/saved-searches/'.$id, $de)->assertOk()->assertJsonPath('data.filter_labels.2.label', 'Webentwickler');
        $this->deleteJson('/api/alerts/'.$id)->assertForbidden();
    }

    public function test_store_validates_input(): void
    {
        Sanctum::actingAs($this->employer());

        $this->postJson('/api/alerts', ['keywords' => ['x'], 'search_criteria' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'keywords', 'search_criteria']);

        $this->assertDatabaseCount(ResumeAlert::class, 0);
    }

    public function test_destroy_deletes_own_alerts_and_forbids_others(): void
    {
        $employer = $this->employer();
        $mine = ResumeAlert::factory()->for($employer)->create();
        $theirs = ResumeAlert::factory()->create();
        Sanctum::actingAs($employer);

        $this->deleteJson("/api/alerts/{$theirs->id}")
            ->assertForbidden()
            ->assertExactJson(['message' => 'You can only delete your own alerts.']);
        $this->assertModelExists($theirs);

        $this->deleteJson("/api/alerts/{$mine->id}")->assertNoContent();
        $this->assertModelMissing($mine);

        $this->deleteJson("/api/alerts/{$mine->id}")->assertNotFound();
    }

    public function test_alerts_are_for_employers_only(): void
    {
        $alert = ResumeAlert::factory()->create();
        $this->getJson('/api/alerts')->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/alerts')->assertForbidden();
        $this->postJson('/api/alerts', ['name' => 'x'])->assertForbidden();
        $this->deleteJson("/api/alerts/{$alert->id}")->assertForbidden();

        $this->assertModelExists($alert);
    }
}
