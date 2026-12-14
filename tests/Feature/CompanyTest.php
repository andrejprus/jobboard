<?php

namespace Tests\Feature;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_regression_company_routes_are_implemented(): void
    {
        $employer = $this->employer();
        $employer->company->update(['name' => 'Acme', 'slug' => 'acme']);

        $this->getJson('/api/companies')->assertOk()->assertJsonPath('data.0.slug', 'acme');
        $this->getJson('/api/companies/acme')->assertOk()->assertJsonPath('id', $employer->company->id);

        Sanctum::actingAs($employer);
        $this->putJson("/api/companies/{$employer->company->id}", ['description' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('description', 'Updated');

        Sanctum::actingAs($this->employerWithoutCompany());
        $this->postJson('/api/companies', ['name' => 'Brand New'])->assertCreated();
    }

    public function test_index_paginates_companies_by_name_with_active_job_counts(): void
    {
        $zeta = Company::factory()->create(['name' => 'Zeta']);
        $alpha = Company::factory()->create(['name' => 'Alpha']);
        JobListing::factory()->count(2)->for($alpha)->create();
        JobListing::factory()->for($alpha)->create(['status' => 'closed']);
        JobListing::factory()->for($zeta)->create(['status' => 'closed']);

        $this->getJson('/api/companies')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('current_page', 1)
            ->assertJsonPath('data.0.name', 'Alpha')
            ->assertJsonPath('data.0.jobs_count', 2)
            ->assertJsonPath('data.1.name', 'Zeta')
            ->assertJsonPath('data.1.jobs_count', 0);
    }

    public function test_show_returns_the_company_with_its_active_jobs(): void
    {
        $company = Company::factory()->create(['slug' => 'acme']);
        $open = JobListing::factory()->for($company)->create();
        JobListing::factory()->for($company)->create(['status' => 'closed']);

        $this->getJson('/api/companies/acme')
            ->assertOk()
            ->assertJsonPath('slug', 'acme')
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.id', $open->id)
            ->assertJsonStructure(['jobs' => [['category' => ['name'], 'job_type' => ['name']]]]);

        $this->getJson('/api/companies/unknown')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_v1_company_vacancies_are_paginated_in_stable_order(): void
    {
        $company = Company::factory()->create(['slug' => 'acme']);
        $jobs = JobListing::factory()->count(12)->for($company)->create(['created_at' => now()]);
        JobListing::factory()->for($company)->create(['status' => 'closed']);
        JobListing::factory()->for($company)->create(['is_draft' => true]);
        JobListing::factory()->create();

        $url = '/api/v1/public/companies/acme';
        $first = $this->getJson($url)->assertOk()->assertJsonCount(10, 'data.jobs')
            ->assertJsonPath('data.jobs_count', 12)->assertJsonPath('meta.jobs.last_page', 2);
        $second = $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(2, 'data.jobs')->assertJsonPath('meta.jobs.current_page', 2);
        $seen = [...array_column($first->json('data.jobs'), 'id'), ...array_column($second->json('data.jobs'), 'id')];
        $this->assertSame(array_reverse($jobs->modelKeys()), $seen);
        $this->getJson($url.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson('/api/companies/acme')->assertOk()->assertJsonCount(12, 'jobs');
    }

    public function test_store_creates_the_employers_company(): void
    {
        $employer = $this->employerWithoutCompany();
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/companies', [
            'name' => 'Brand New Co',
            'description' => 'Hello',
            'website' => 'https://brand.test',
            'logo' => 'https://brand.test/logo.png',
        ]);

        $response->assertCreated()
            ->assertJsonPath('name', 'Brand New Co')
            ->assertJsonPath('user_id', $employer->id)
            ->assertJsonPath('website', 'https://brand.test');
        $this->assertMatchesRegularExpression('/^brand-new-co-[a-z0-9]{5}$/', $response->json('slug'));
        $this->assertSame('Brand New Co', $employer->fresh()->company->name);
    }

    public function test_owner_can_create_another_company_and_choose_it_without_changing_the_first(): void
    {
        $employer = $this->employer();
        $first = $employer->company;
        Sanctum::actingAs($employer);
        $second = $this->postJson('/api/companies', ['name' => 'Second'])->assertCreated()
            ->assertJsonPath('user_id', $employer->id)->json('id');
        $this->assertSame(2, $employer->ownedCompanies()->count());
        $this->assertSame($first->id, $employer->fresh()->company->id);
        $this->getJson('/api/v1/employer/companies')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/employer/company?company_id='.$second)->assertOk()->assertJsonPath('data.name', 'Second');
        $this->patchJson('/api/v1/employer/company?company_id='.$second, ['name' => 'Renamed second'])->assertOk();
        $this->assertSame('Renamed second', $employer->ownedCompanies()->findOrFail($second)->name);
        $this->assertSame($first->name, $first->fresh()->name);
    }

    public function test_store_validates_input(): void
    {
        Sanctum::actingAs($this->employerWithoutCompany());

        $this->postJson('/api/companies', ['website' => 'not a url', 'logo' => 'nope'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'website', 'logo']);
    }

    public function test_store_and_update_are_for_employers_only(): void
    {
        $company = Company::factory()->create();
        $this->postJson('/api/companies', ['name' => 'X'])->assertUnauthorized();
        $this->putJson("/api/companies/{$company->id}", ['name' => 'X'])->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->postJson('/api/companies', ['name' => 'X'])->assertForbidden()->assertJsonStructure(['message']);
        $this->putJson("/api/companies/{$company->id}", ['name' => 'X'])->assertForbidden();

        $this->assertSame(1, Company::count());
    }

    public function test_update_renames_the_company_and_refreshes_its_slug(): void
    {
        $employer = $this->employer();
        $company = $employer->company;
        $company->update(['name' => 'Old', 'slug' => 'old-xxxxx']);
        Sanctum::actingAs($employer);

        $this->putJson("/api/companies/{$company->id}", ['description' => 'Same name'])
            ->assertOk()
            ->assertJsonPath('slug', 'old-xxxxx');

        $this->putJson("/api/companies/{$company->id}", ['name' => 'Old'])
            ->assertOk()
            ->assertJsonPath('slug', 'old-xxxxx');

        $response = $this->putJson("/api/companies/{$company->id}", ['name' => 'New Name'])->assertOk();
        $this->assertMatchesRegularExpression('/^new-name-[a-z0-9]{5}$/', $response->json('slug'));
        $this->assertSame('New Name', $company->fresh()->name);
    }

    public function test_update_is_limited_to_the_owner(): void
    {
        $company = Company::factory()->create(['name' => 'Theirs']);
        Sanctum::actingAs($this->employer());

        $this->putJson("/api/companies/{$company->id}", ['name' => 'Mine now'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'You can only edit your own company.']);
        $this->putJson('/api/companies/999', ['name' => 'Missing'])->assertNotFound();

        $this->assertSame('Theirs', $company->fresh()->name);
    }

    public function test_update_validates_input(): void
    {
        $employer = $this->employer();
        Sanctum::actingAs($employer);

        $this->putJson("/api/companies/{$employer->company->id}", ['name' => '', 'website' => 'bad'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'website']);
    }
}
