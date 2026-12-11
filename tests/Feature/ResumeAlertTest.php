<?php

namespace Tests\Feature;

use App\Models\Notifications\ResumeAlert;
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
