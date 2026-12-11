<?php

namespace Tests\Feature\HttpValidation\Leaf111;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class CatalogHttpValidationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('publicPages')]
    public function test_public_list_validates_page(string $path, string $pagePath): void
    {
        $this->getJson($path.'?page%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors(['page']);
        $this->getJson($path.'?page=2')->assertOk()->assertJsonPath($pagePath, 2);
    }

    public static function publicPages(): array
    {
        return [
            'legacy jobs' => ['/api/jobs', 'meta.current_page'],
            'public jobs' => ['/api/v1/public/jobs', 'meta.current_page'],
            'legacy companies' => ['/api/companies', 'current_page'],
            'public companies' => ['/api/v1/public/companies', 'meta.current_page'],
            'public references' => ['/api/v1/public/references/skills', 'meta.current_page'],
        ];
    }

    public function test_admin_content_validates_page(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/content?page=0')->assertUnprocessable()->assertJsonValidationErrors(['page']);
        $this->getJson('/api/v1/admin/content?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
    }

    public function test_geography_rejects_an_identifier_outside_the_integer_range(): void
    {
        $this->getJson('/api/v1/regions/99999999999999999999999')
            ->assertNotFound();
    }

    public function test_geography_write_validates_the_locale_used_in_its_response(): void
    {
        $region = $this->geographicRegion('LT', 'LT-TEST', 'Fixture region');
        $city = $this->geographicCity($region, 'Fixture city');
        Sanctum::actingAs($this->admin());
        $path = '/api/v1/admin/geography/regions/'.$region->id;

        $this->patchJson($path.'?locale%5B%5D=ru', ['name' => 'Changed region'])
            ->assertUnprocessable()->assertJsonValidationErrors(['locale']);
        $this->assertSame('Fixture region', $region->fresh()->name);

        $this->patchJson($path.'?locale=ru', ['labels' => ['ru' => 'Название области']])
            ->assertOk()->assertJsonPath('data.name', 'Название области');
        $this->getJson('/api/v1/cities/'.$city->id.'?locale=ru')
            ->assertOk()->assertJsonPath('data.region.name', 'Название области');
    }

    public function test_employer_lists_validate_page_and_preserve_company_scope(): void
    {
        $employer = $this->employer();
        $otherCompanyId = $this->employer()->company->id;
        Sanctum::actingAs($employer);

        foreach (['/api/v1/employer/jobs', '/api/v1/employer/job-form/drafts'] as $path) {
            $this->getJson($path.'?page=-1')->assertUnprocessable()->assertJsonValidationErrors(['page']);
            $this->getJson($path.'?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
            $this->getJson($path.'?company_id='.$otherCompanyId)->assertForbidden();
        }
    }

    public function test_draft_create_and_update_enforce_different_input_contracts(): void
    {
        Sanctum::actingAs($this->employer());
        $path = '/api/v1/employer/job-form/drafts';

        $this->postJson($path, ['revision' => 1, 'form' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['revision']);
        $this->postJson($path, ['form' => ['salary' => ['currency' => 'E2R']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['form.salary.currency']);
        $id = $this->postJson($path, ['form' => ['salary' => ['currency' => 'eur', 'min' => '999999999.99']]])
            ->assertCreated()->assertJsonPath('data.form.salary.currency', 'EUR')->json('data.id');

        $this->patchJson($path.'/'.$id, ['form' => [], 'job_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['revision', 'job_id']);
        $this->patchJson($path.'/'.$id, ['form' => [], 'revision' => 1])
            ->assertOk()->assertJsonPath('data.revision', 2);
    }

    public function test_department_names_are_unique_within_the_authorized_company(): void
    {
        $first = $this->employer();
        $second = $this->employer();
        $path = '/api/v1/employer/job-form/departments';

        Sanctum::actingAs($first);
        $this->postJson($path, ['name' => 'Engineering', 'company_id' => $second->company->id])->assertForbidden();
        $this->postJson($path, ['name' => 'Engineering', 'company_id' => ['12']])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id']);
        $this->postJson($path, ['name' => 'Engineering'])->assertCreated();
        $this->postJson($path, ['name' => 'Engineering'])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        Sanctum::actingAs($second);
        $this->postJson($path, ['name' => 'Engineering'])->assertCreated();
        $this->assertDatabaseCount(JobFormDepartment::class, 2);
    }

    public function test_legacy_salary_fields_keep_accepting_display_strings(): void
    {
        Sanctum::actingAs($this->employer());
        $category = Category::factory()->create();
        $type = JobType::factory()->create();

        $this->postJson('/api/jobs', [
            'title' => 'Platform engineer', 'description' => 'Engineering team', 'location' => 'Remote',
            'company_name' => 'Fixture company', 'category_id' => $category->id, 'job_type_id' => $type->id,
            'salary_range' => 'Negotiable depending on experience', 'currency' => 'TBD',
        ])->assertCreated();
        $this->assertDatabaseHas(JobListing::class, ['salary_range' => 'Negotiable depending on experience', 'currency' => 'TBD']);
    }
}
