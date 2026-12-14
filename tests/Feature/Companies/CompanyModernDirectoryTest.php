<?php

namespace Tests\Feature\Companies;

use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyModernDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/companies';

    public function test_company_images_have_a_separate_budget_and_keep_session_visibility(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create();
        $file = '48cc6604-8408-4cd7-80e9-30daf436bc7a.webp';
        $url = '/api/v1/public/company-media/'.$company->id.'/'.$file;
        $company->update(['logo' => $url]);
        $this->profile($company, ['profile_visibility' => CompanyProfileVisibility::AuthenticatedUsers, 'media' => [$file => 'logo']]);
        Storage::disk('local')->put('company-media/'.$company->id.'/'.$file, file_get_contents(public_path('maps/vilnius.webp')));
        $this->get($url)->assertNotFound();
        $this->actingAs($this->employer());
        config(['api.rate_limits.authenticated_per_minute' => 1, 'api.rate_limits.public_media_per_minute' => 2]);
        $this->get($url)->assertOk();
        $this->get($url)->assertTooManyRequests();
        $this->getJson(self::API)->assertOk()->assertJsonFragment(['id' => $company->id, 'slug' => $company->slug]);
        $this->getJson(self::API)->assertTooManyRequests();
    }

    public function test_private_accounts_are_hidden_across_html_legacy_api_directory_and_media(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create(['name' => 'Nacre Corporate', 'description' => 'Candidate research']);
        $file = '48cc6604-8408-4cd7-80e9-30daf436bc7a.webp';
        $company->update(['logo' => '/api/v1/public/company-media/'.$company->id.'/'.$file]);
        $this->profile($company, ['profile_visibility' => CompanyProfileVisibility::Private, 'media' => [$file => 'logo']]);
        Storage::disk('local')->put('company-media/'.$company->id.'/'.$file, 'demo image');
        $publicPath = '/companies/'.$company->slug;

        $this->get($publicPath)->assertNotFound();
        $this->getJson(self::API.'/'.$company->slug)->assertNotFound();
        $this->getJson('/api'.$publicPath)->assertNotFound();
        $this->getJson(self::API.'?q=Nacre')->assertOk()->assertJsonCount(0, 'data');
        $this->get($company->logo)->assertNotFound();

        $company->publicProfile()->update(['profile_visibility' => CompanyProfileVisibility::AuthenticatedUsers]);
        $this->getJson(self::API.'/'.$company->slug)->assertNotFound();
        Sanctum::actingAs($this->seeker());
        $this->getJson(self::API.'/'.$company->slug)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($publicPath)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')->assertDontSee('<title>Nacre Corporate', false);

        $company->forceFill(['company_status' => CompanyStatus::Suspended])->save();
        $this->getJson(self::API.'/'.$company->slug)->assertNotFound();
    }

    public function test_directory_privacy_also_covers_filter_sort_legacy_description_and_seo(): void
    {
        $company = Company::factory()->create(['name' => 'Lost Key', 'description' => 'Only Managers Know', 'website' => 'https://private.example']);
        $this->profile($company, [
            'employee_count' => 185,
            'tagline' => 'Distinctive Internal Wording',
            'translations' => ['lt' => ['description' => 'Lietuviškas privatus tekstas']],
            'privacy' => ['employees_count' => false, 'business_information' => false,
                'company_contact_details' => false, 'headquarters_address' => false, 'office_addresses' => false],
            'public_email' => 'protected@example.test',
            'public_address' => 'Confidential office',
        ]);

        $this->getJson(self::API.'/'.$company->slug)->assertOk()->assertJsonPath('data.description', null)
            ->assertJsonPath('data.profile.employee_count', null)->assertJsonPath('data.profile.tagline', null)
            ->assertJsonMissingPath('data.profile.translations')->assertDontSee('protected@example.test')->assertDontSee('Confidential office');
        $this->getJson('/api/companies')->assertOk()->assertJsonPath('data.0.description', null)->assertJsonPath('data.0.website', null);
        $this->getJson(self::API.'?q=Only+Managers+Know')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'?q=Lost+Key&size_group=medium')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/companies/'.$company->slug)->assertOk()->assertDontSee('Only Managers Know')->assertDontSee('Confidential office');
        $this->get('/companies?q=Lost+Key')->assertOk()->assertSeeText('Lost Key')
            ->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('/companies?q=Lost+Key&size_group=medium')->assertOk()->assertDontSeeText('Lost Key');
        $this->get('/companies?q=Lost+Key&page=2')->assertNotFound();
    }

    public function test_multi_value_filters_combine_any_technologies_and_all_public_benefits(): void
    {
        $taxon = $this->reference('industries', 'root-software');
        $child = $this->reference('industries', 'child-software', $taxon);
        $laravel = $this->reference('technologies', 'laravel');
        $symfony = $this->reference('technologies', 'symfony');
        $training = $this->reference('benefits', 'training');
        $insurance = $this->reference('benefits', 'insurance');
        $targets = Company::factory()->count(3)->create(['name' => 'Violet Systems']);

        foreach ($targets as $position => $company) {
            $this->profile($company, ['industry_id' => $child, 'employee_count' => [185, 7, 80][$position], 'work_modes' => ['remote']]);
            foreach ([$position === 1 ? $symfony : $laravel, $training, $insurance] as $entry) {
                $company->catalogSelections()->create([
                    'kind' => $entry->kind, 'reference_id' => $entry->id, 'is_public' => $position !== 2 || ! $entry->is($insurance),
                ]);
            }
        }

        $query = http_build_query([
            'q' => 'Violet', 'industry_id' => $taxon->id, 'work_mode' => 'remote', 'sort' => 'employees_count',
            'benefit_ids' => $training->id.','.$insurance->id, 'technology_ids' => $laravel->id.','.$symfony->id,
        ]);
        $this->getJson(self::API.'?'.$query)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $targets[0]->id)->assertJsonPath('data.1.id', $targets[1]->id)
            ->assertJsonPath('data.0.branding.size_group', 'medium')
            ->assertJsonPath('data.0.branding.work_modes', ['remote']);
        $this->getJson(self::API.'?technology_ids='.$training->id)->assertUnprocessable()->assertJsonValidationErrors('technology_ids');
        $this->getJson(self::API.'?sort=private_column')->assertUnprocessable()->assertJsonValidationErrors('sort');
    }

    public function test_extended_company_offices_and_matching_salary_are_public_only(): void
    {
        $this->reference('currencies', 'EUR');
        $country = Country::factory()->create();
        $region = Region::factory()->for($country)->create();
        $cities = City::factory()->for($country)->for($region)->count(2)->create();
        $companies = Company::factory()->count(2)->create();
        foreach ($companies as $offset => $company) {
            $this->profile($company);
            $company->offices()->create([
                'name' => $offset ? 'Staff entrance' : 'Visitor entrance',
                'location_type' => 'branch',
                'country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $cities[$offset]->id,
                'street' => 'Studio Lane', 'building_number' => '10', 'is_public' => $offset === 0, 'is_active' => true,
            ]);
            $job = JobListing::factory()->published()->for($company)->create();
            JobFormDetails::factory()->for($job, 'job')->create(['data' => ['salary' => [
                'min' => 2500, 'max' => 3000, 'currency' => 'EUR', 'period' => 'monthly', 'basis' => $offset ? 'net' : 'gross', 'visible' => true,
            ]]]);
        }
        $this->getJson(self::API.'?city_ids='.$cities[0]->id.','.$cities[1]->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $companies[0]->id);
        $this->getJson(self::API.'?salary_min=2400&salary_period=monthly')->assertUnprocessable()->assertJsonValidationErrors(['salary_currency', 'salary_tax_type']);
        $this->getJson(self::API.'?salary_min=2400&salary_currency=EUR&salary_period=monthly&salary_tax_type=gross')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $companies[0]->id);
        $this->getJson(self::API.'/'.$companies[0]->slug)->assertOk()->assertJsonPath('data.sections.locations.0.name', 'Visitor entrance');
        $this->get('/companies/'.$companies[0]->slug)->assertOk()->assertSee('Visitor entrance')->assertSee('Studio Lane');
        $this->get('/companies/'.$companies[1]->slug)->assertOk()->assertDontSee('Staff entrance');
    }

    public function test_directory_pagination_keeps_identical_sort_values_and_filter_links_stable(): void
    {
        $companies = Company::factory()->count(17)->create(['name' => 'Matched studio']);
        Company::factory()->create(['name' => 'Another studio']);
        $criteria = '?q=Matched&sort=company_name';
        $first = $this->getJson(self::API.$criteria)->assertOk()->assertJsonCount(15, 'data');
        $second = $this->getJson(self::API.$criteria.'&page=2')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame($companies->modelKeys(), [...array_column($first->json('data'), 'id'), ...array_column($second->json('data'), 'id')]);
        $lastPage = $this->get('/companies'.$criteria.'&page=2')->assertOk();
        $lastPage->assertSee('/companies/_/q/Matched/sort/company_name', false)
            ->assertSee('/companies/'.$companies[16]->slug, false)->assertDontSee('/companies/'.$companies[0]->slug, false);
        $this->get('/companies?page=2')->assertOk()->assertSee('/companies/_/page/2', false);
    }

    public function test_directory_relevance_prioritizes_exact_prefix_and_other_name_matches(): void
    {
        $description = Company::factory()->create(['name' => 'A Design Team', 'description' => 'Services for Aušra Studio']);
        $contains = Company::factory()->create(['name' => 'A Partner of Aušra Studio']);
        $prefix = Company::factory()->create(['name' => 'Aušra Studio Research']);
        $exact = Company::factory()->create(['name' => 'Aušra Studio']);
        $anotherExact = Company::factory()->create(['name' => 'Aušra Studio']);
        $search = '?'.http_build_query(['q' => 'AUŠRA STUDIO']);

        $results = $this->getJson(self::API.$search)->assertOk();
        $this->assertSame([$exact->id, $anotherExact->id, $prefix->id, $contains->id, $description->id], array_column($results->json('data'), 'id'));
        $this->getJson(self::API.$search.'&sort=company_name')->assertOk()->assertJsonPath('data.0.id', $description->id);
    }

    public function test_saved_company_searches_do_not_mix_with_job_searches_or_other_candidates(): void
    {
        $route = '/api/v1/candidate/company-searches';
        $this->getJson($route)->assertUnauthorized();
        $owner = $this->seeker();
        Sanctum::actingAs($owner);
        $saved = $this->postJson($route, ['title' => 'Remote studios', 'work_mode' => 'remote', 'size_group' => 'medium'])
            ->assertCreated()->assertJsonPath('data.filters.work_mode', 'remote');
        $id = $saved->json('data.id');
        $this->getJson($route)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/candidate/saved-searches')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/v1/candidate/saved-searches/'.$id)->assertNotFound();
        $this->patchJson('/api/v1/candidate/saved-searches/'.$id, ['title' => 'Wrong kind'])->assertNotFound();
        $this->patchJson($route.'/'.$id, ['title' => 'Studios'])->assertOk()->assertJsonPath('data.filters.work_mode', 'remote');
        $this->getJson($route)->assertOk()->assertJsonPath('data.0.title', 'Studios');

        Sanctum::actingAs($this->seeker());
        $this->getJson($route)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($route.'/'.$id, ['title' => 'Another account'])->assertNotFound();
        $this->deleteJson($route.'/'.$id)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->deleteJson($route.'/'.$id)->assertNoContent();
        $this->getJson($route)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_only_opted_in_team_members_are_displayed_and_contacts_have_separate_permission(): void
    {
        $company = Company::factory()->create();
        $profile = $this->profile($company, ['privacy' => ['individual_employee_contacts' => false]]);
        CompanyMember::factory()->for($company)->create([
            'is_public_contact' => true, 'active' => true, 'position' => 'People lead', 'work_email' => 'people@example.test',
        ]);
        CompanyMember::factory()->for($company)->create([
            'is_public_contact' => false, 'active' => true, 'position' => 'Internal security',
        ]);
        $path = self::API.'/'.$company->slug;
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data.sections.team')
            ->assertJsonPath('data.sections.team.0.job_title', 'People lead')->assertDontSee('people@example.test')->assertDontSee('Internal security');

        $profile->update(['privacy' => ['public_team_members' => true, 'individual_employee_contacts' => true]]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.sections.team.0.work_email', 'people@example.test');
        $profile->update(['privacy' => ['public_team_members' => false, 'individual_employee_contacts' => true]]);
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data.sections.team');
    }

    public function test_localized_profiles_publish_reciprocal_languages_and_tab_variants_are_noindex(): void
    {
        $company = Company::factory()->create(['description' => 'Public employer story']);
        $this->profile($company, ['translations' => ['lt' => ['description' => 'Paskelbta įmonės istorija']]]);
        $path = '/companies/'.$company->slug;
        $this->get($path.'?lang=lt')->assertOk()->assertSeeText('Paskelbta įmonės istorija')
            ->assertSee('hreflang="en"', false)->assertSee('hreflang="lt"', false)
            ->assertDontSee('hreflang="de"', false);
        $this->get($path.'?lang=en')->assertOk()->assertSee('hreflang="lt"', false)->assertSeeText('Public employer story');
        $this->get($path.'?lang=lt&tab=contact')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertDontSee('hreflang="lt"', false);
    }

    public function test_gallery_asset_visibility_applies_to_the_direct_file_and_public_metadata(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create();
        $visible = 'ec7bd434-f5ad-4634-9eed-43f3cc518059.webp';
        $hidden = '2aafba85-2b2c-4b2d-89af-0d16a4357937.webp';
        $profile = $this->profile($company, [
            'media' => [$visible => 'office', $hidden => 'team'],
            'media_metadata' => [
                $visible => ['title' => 'Open studio', 'translations' => ['lt' => ['title' => 'Atvira studija']]],
                $hidden => ['title' => 'Private team day', 'visibility' => 'company_members'],
            ],
        ]);
        foreach ([$visible, $hidden] as $file) {
            Storage::disk('local')->put('company-media/'.$company->id.'/'.$file, file_get_contents(public_path('maps/vilnius.webp')));
        }
        $this->getJson(self::API.'/'.$company->slug, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.profile.gallery.0.title', 'Atvira studija')->assertDontSee('Private team day')
            ->assertJsonCount(1, 'data.profile.gallery');
        $public = '/api/v1/public/company-media/'.$company->id.'/';
        $this->get($public.$visible)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($public.$hidden)->assertNotFound();
        $profile->update(['privacy' => ['media_gallery' => false]]);
        $this->get($public.$visible)->assertNotFound();
        $this->getJson(self::API.'/'.$company->slug)->assertOk()->assertJsonCount(0, 'data.profile.gallery');
    }

    private function profile(Company $company, array $fields = []): CompanyProfile
    {
        return CompanyProfile::factory()->for($company)->create($fields);
    }

    private function reference(string $kind, string $code, ?ReferenceEntry $parent = null): ReferenceEntry
    {
        $entry = new ReferenceEntry;
        $entry->forceFill(['kind' => $kind, 'code' => $code, 'parent_id' => $parent?->id, 'name' => $code, 'active' => true])->save();

        return $entry;
    }
}
