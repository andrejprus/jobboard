<?php

namespace Tests\Feature\Companies;

use App\Enums\Companies\CompanyLocationType;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Localization\ManagedLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyManagementTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer/company';

    public function test_editable_departments_survive_full_profile_round_trip(): void
    {
        Sanctum::actingAs($this->employer());
        $departments = array_map(fn (int $number) => ['name' => 'Team '.$number], range(1, 81));
        $this->patchJson(self::API, ['profile_revision' => 0, 'departments' => $departments])
            ->assertOk()->assertJsonCount(81, 'data.departments');
        $saved = $this->getJson(self::API)->assertOk()->assertJsonCount(81, 'data.departments')->json('data');
        $items = array_map(fn ($row) => ['id' => $row['id'], 'name' => $row['name']], $saved['departments']);
        $items[0]['name'] = 'Renamed department';
        $this->patchJson(self::API, ['profile_revision' => $saved['profile_revision'], 'departments' => $items])->assertOk();
        $this->getJson(self::API)->assertOk()->assertJsonCount(81, 'data.departments')
            ->assertJsonFragment(['name' => 'Renamed department'])->assertJsonFragment(['name' => 'Team 81']);
    }

    public function test_manager_saves_related_sections_and_private_fields_via_the_existing_endpoint(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $region = Region::factory()->for($country)->create();
        ManagedLocale::query()->updateOrCreate(['code' => 'lt'], ['name' => 'Lietuvių', 'active' => true]);
        $benefit = $this->reference('benefits', 'training');
        $platform = $this->reference('social_platforms', 'linkedin');
        $legal = $this->reference('legal_forms', 'lt-uab', $country->id);
        Sanctum::actingAs($owner);

        $this->patchJson(self::API, [
            'profile_revision' => 0,
            'name' => 'Modern employer',
            'short_name' => 'Modern',
            'tagline' => 'Build useful software',
            'employee_count' => 185,
            'company_type' => 'private_company',
            'registration_country_id' => $country->id,
            'legal_form_id' => $legal->id,
            'tax_number' => 'EXAMPLE-TEST',
            'translations' => ['lt' => ['tagline' => 'Kuriame naudingą programinę įrangą']],
            'privacy' => ['employees_count' => false],
            'work_modes' => ['office', 'hybrid', 'remote'],
            'workplace' => ['schedule_types' => ['flexible'], 'standard_working_hours_per_week' => 38.5],
            'career' => ['junior_positions_available' => true],
            'compensation' => ['salary_transparency_policy' => 'always_disclosed'],
            'offices' => [['name' => 'HQ', 'location_type' => 'headquarters', 'country_code' => 'LT', 'region_id' => $region->id,
                'latitude' => 0, 'longitude' => 25, 'is_public' => true]],
            'contacts' => [['kind' => 'hr_email', 'value' => 'private@example.test']],
            'company_social_links' => [['platform_id' => $platform->id, 'url' => 'https://linkedin.example.test/modern', 'is_public' => true]],
            'catalog_selections' => [['kind' => 'benefits', 'reference_id' => $benefit->id, 'is_public' => true,
                'details' => ['custom_description' => 'Professional development every quarter']]],
            'departments' => [['name' => 'Product engineering', 'is_public' => true]],
            'hiring_stages' => [['name' => 'Application', 'is_public' => true, 'translations' => ['lt' => ['name' => 'Paraiška']]]],
        ])->assertOk()
            ->assertJsonPath('data.profile.size_group', 'medium')
            ->assertJsonPath('data.profile.tax_number', 'EXAMPLE-TEST')
            ->assertJsonPath('data.offices.0.country_code', 'LT')
            ->assertJsonPath('data.offices.0.is_headquarters', true)
            ->assertJsonPath('data.contacts.0.is_public', false)
            ->assertJsonPath('data.catalog_selections.0.details.custom_description', 'Professional development every quarter')
            ->assertJsonPath('data.hiring_stages.0.translations.lt.name', 'Paraiška')
            ->assertJsonPath('data.profile_revision', 1);

        $this->getJson(self::API)->assertOk()->assertJsonPath('data.profile.translations.lt.tagline', 'Kuriame naudingą programinę įrangą')
            ->assertJsonPath('data.departments.0.name', 'Product engineering')
            ->assertJsonCount(1, 'data.profile_history')
            ->assertJsonPath('data.profile_completion.percent', 50);
        $this->assertSame(CompanyLocationType::Headquarters, $company->offices()->sole()->location_type);

        $this->patchJson(self::API, ['profile_revision' => 0, 'tagline' => 'Stale'])
            ->assertConflict();
        $this->getJson(self::API)->assertJsonPath('data.profile.tagline', 'Build useful software');
    }

    public function test_company_ids_and_scoped_rows_cannot_cross_the_tenant_boundary(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $anotherOwner = $this->employer();
        $other = $anotherOwner->company()->firstOrFail();
        $foreign = $other->offices()->create(['name' => 'Excluded address', 'location_type' => 'branch']);
        $viewer = $this->employer();
        CompanyMember::factory()->for($company)->for($viewer, 'user')->create(['role' => TeamMemberRole::Viewer]);
        Sanctum::actingAs($owner);

        $this->patchJson(self::API, [
            'offices' => [['id' => $foreign->id, 'name' => 'Cross-tenant rename', 'location_type' => 'branch']],
            'tagline' => 'This must roll back',
        ])->assertUnprocessable()->assertJsonValidationErrors('offices');
        $this->assertSame('Excluded address', $foreign->fresh()->name);
        $this->assertNull($company->publicProfile()->first()?->tagline);
        $this->patchJson(self::API, ['settings' => ['default_job_location' => $foreign->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('settings.default_job_location');

        $this->patchJson(self::API, ['tax_number' => 'TEST-PRIVATE'])->assertOk();
        Sanctum::actingAs($viewer);
        $scoped = self::API.'?company_id='.$company->id;
        $this->getJson($scoped)->assertOk()->assertJsonMissingPath('data.profile.tax_number')->assertJsonMissingPath('data.contacts');
        $this->patchJson($scoped, ['tagline' => 'Unauthorized'])->assertForbidden();
    }

    public function test_hierarchy_and_invalid_locations_prevent_partial_saves(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $first = $company->departments()->create(['name' => 'First']);
        $second = $company->departments()->create(['name' => 'Second']);
        $country = Country::factory()->create();
        $anotherCountry = Country::factory()->create();
        $region = Region::factory()->for($anotherCountry)->create();
        Sanctum::actingAs($owner);

        $this->patchJson(self::API, ['offices' => [[
            'name' => 'Office', 'location_type' => 'branch', 'country_id' => $country->id, 'region_id' => $region->id,
        ]]])->assertUnprocessable()->assertJsonValidationErrors('offices.0.region_id');
        $this->patchJson(self::API, ['departments' => [
            ['id' => $first->id, 'name' => 'First', 'parent_id' => $second->id],
            ['id' => $second->id, 'name' => 'Second', 'parent_id' => $first->id],
        ]])->assertUnprocessable()->assertJsonValidationErrors('departments.0.parent_id');
        $this->assertSame(0, $company->offices()->count());
        $this->assertNull($first->fresh()->parent_id);
    }

    public function test_credentials_cannot_be_self_verified_or_reference_another_company_document(): void
    {
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $other = $this->employer()->company()->firstOrFail();
        $document = $other->documents()->create([
            'type' => 'certificate',
            'visibility' => 'private',
            'title' => 'Test document',
            'filename' => 'test.pdf',
            'path' => 'test.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 199,
        ]);
        Sanctum::actingAs($owner);

        $certificate = ['title' => 'Test credential', 'issuer' => 'Fictional issuer', 'is_public' => true];
        $this->patchJson(self::API, ['certifications' => [[...$certificate, 'document_id' => $document->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('certifications.0.document_id');
        $this->patchJson(self::API, ['certifications' => [[...$certificate, 'verification_status' => 'verified']]])
            ->assertUnprocessable()->assertJsonValidationErrors('certifications.0');
        $this->patchJson(self::API, ['certifications' => [$certificate]])->assertOk()
            ->assertJsonPath('data.certifications.0.verification_status', 'unverified');
        $this->assertSame(1, $company->certifications()->count());
    }

    private function reference(string $kind, string $code, ?int $countryId = null): ReferenceEntry
    {
        $entry = new ReferenceEntry;
        $entry->forceFill(['kind' => $kind, 'code' => $code, 'name' => $code, 'active' => true, 'country_id' => $countryId])->save();

        return $entry;
    }
}
