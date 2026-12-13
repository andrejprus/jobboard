<?php

namespace Tests\Feature\Jobs;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AdditionalJobFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_work_conditions_and_all_certifications_are_combined_for_jobs_and_saved_searches(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $first = $catalog->write('certifications', null, ['name' => 'Analytics associate']);
        $second = $catalog->write('certifications', null, ['name' => 'Cloud architect']);
        $catalog->write('contract_types', null, ['name' => 'Analyst contract', 'code' => 'analyst_contract']);
        $conditions = ['schedule_type' => 'night_shift', 'contract_type' => 'analyst_contract', 'business_travel_required' => true];
        $matching = $this->vacancy($conditions, [$first->id], [$second->id]);
        $other = $this->vacancy($conditions, [$first->id], []);
        $this->vacancy($conditions, [], [$second->id]);
        foreach (['schedule_type' => 'fixed', 'contract_type' => 'temporary', 'business_travel_required' => false] as $key => $value) {
            $this->vacancy([$key => $value] + $conditions, [$first->id], [$second->id]);
        }

        $params = [...$conditions, 'business_travel_required' => '1', 'certifications' => [$first->id, $second->id]];
        $query = http_build_query($params);
        $this->withoutVite();
        $this->get('/jobs?'.$query)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee($matching->slug)->assertDontSee($other->slug);
        $this->getJson('/api/v1/public/jobs?'.$query)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $matching->id);
        $this->actingAs(User::factory()->seeker()->create());
        $this->getJson('/api/v1/candidate/jobs?'.$query)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $matching->id);
        $result = $this->postJson('/api/v1/candidate/saved-searches', ['title' => 'Night jobs', ...$params])
            ->assertCreated();
        foreach ($params as $key => $value) {
            $result->assertJsonPath('data.filters.'.$key, $value);
        }
    }

    public function test_invalid_inactive_duplicate_and_wrong_kind_filters_are_rejected(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $wrong = $catalog->write('contract_types', null, ['name' => 'Analyst contract']);
        $inactive = $catalog->write('certifications', null, ['name' => 'Archived', 'active' => false]);
        $endpoint = '/api/v1/public/jobs?';
        $this->getJson($endpoint.'schedule_type=unknown&contract_type=missing&business_travel_required=sometimes')
            ->assertUnprocessable()->assertJsonValidationErrors(['schedule_type', 'contract_type', 'business_travel_required']);
        foreach ([$wrong, $inactive] as $entry) {
            $this->getJson($endpoint.'certifications[]='.$entry->id)
                ->assertUnprocessable()->assertJsonValidationErrors('certifications');
        }
        foreach (['certifications[]=1&certifications[]=1', 'certifications[0][id]=1'] as $query) {
            $this->getJson($endpoint.$query)->assertUnprocessable()->assertJsonValidationErrors('certifications.0');
        }
    }

    private function vacancy(array $conditions, array $required, array $preferred): JobListing
    {
        $job = JobListing::factory()->create();
        $job->jobFormDetails()->create(['data' => [
            'conditions' => $conditions,
            'required_certification_ids' => $required,
            'preferred_certification_ids' => $preferred,
        ]]);

        return $job;
    }
}
