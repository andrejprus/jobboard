<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Moderation\ModerationStatus;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PublicJobDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/job-discovery/';

    public function test_taxonomy_uses_canonical_parents_and_only_counts_open_jobs(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = Category::factory()->create(['name' => 'Platform engineering']);
        $root = $catalog->write('categories', $category->id, ['labels' => ['lt' => 'Platformų inžinerija']]);
        $this->assertNotSame($root->id, $root->registry_id);

        $branch = $catalog->write('subcategories', null, ['name' => 'Infrastructure', 'parent_id' => $root->registry_id]);
        $profession = $catalog->write('professions', null, ['name' => 'Reliability Engineer', 'parent_id' => $branch->id]);
        $catalog->write('professions', null, ['name' => 'Engineer', 'parent_id' => $root->registry_id]);
        $catalog->write('positions', null, ['name' => 'Production Engineer', 'parent_id' => $profession->id]);
        $skill = Skill::factory()->create(['name' => 'Observability']);

        $open = JobListing::factory()->published()->for($category)->create(['title' => 'Senior Production Engineer']);
        $open->jobFormDetails()->create(['data' => ['subcategory_id' => (int) $branch->id]]);
        $open->skills()->attach($skill);

        foreach ([
            ['expires_at' => now()->subDay()],
            ['paused_at' => now()],
            ['moderation_status' => ModerationStatus::Rejected],
        ] as $state) {
            $hidden = JobListing::factory()->published()->for($category)->create(['title' => 'Hidden Production Engineer', ...$state]);
            $hidden->jobFormDetails()->create(['data' => ['subcategory_id' => (int) $branch->id]]);
        }
        JobListing::factory()->draft()->for($category)->create();

        $this->getJson(self::API.'categories', ['Accept-Language' => 'lt'])
            ->assertOk()->assertHeader('Content-Language', 'lt')
            ->assertJsonCount(1, 'data.children')->assertJsonPath('data.children.0.name', 'Platformų inžinerija')
            ->assertJsonPath('data.children.0.jobs_count', 1)->assertJsonCount(0, 'data.latest_jobs');
        $this->getJson(self::API.'categories/'.$category->id)->assertOk()
            ->assertJsonPath('data.children.0.name', 'Infrastructure')->assertJsonPath('data.children.0.jobs_count', 1)
            ->assertJsonPath('data.children.1.name', 'Engineer')->assertJsonPath('data.skills.0.name', 'Observability');
        $this->getJson(self::API.'subcategories/'.$branch->id)->assertOk()
            ->assertJsonPath('data.children.0.id', (int) $profession->id)->assertJsonPath('data.children.0.jobs_count', 1);
        $data = $this->getJson(self::API.'professions/'.$profession->id)->assertOk()
            ->assertJsonPath('data.hierarchy.0.id', $category->id)
            ->assertJsonPath('data.hierarchy.1.id', (int) $branch->id)
            ->assertJsonPath('data.latest_jobs.0.id', $open->id)->assertJsonCount(1, 'data.latest_jobs')->json('data');
        $this->getJson('/api/v1/public/jobs?'.http_build_query($data['filters']))->assertOk()
            ->assertJsonPath('data.0.id', $open->id)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/public/jobs/'.$open->slug, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.taxonomy.0.name', 'Platformų inžinerija')
            ->assertJsonPath('data.taxonomy.1.id', (int) $branch->id);

        $catalog->write('categories', $category->id, ['active' => false]);
        $this->getJson(self::API.'professions/'.$profession->id)->assertNotFound();
        $this->getJson(self::API.'categories')->assertOk()->assertJsonCount(0, 'data.children');
        $this->getJson('/api/v1/public/jobs/'.$open->slug)->assertOk()->assertJsonCount(0, 'data.taxonomy');
    }

    public function test_geography_keeps_branch_boundaries_and_public_search_contract(): void
    {
        $region = $this->geographicRegion('LT', 'LT-DISCOVERY', 'Test county');
        $city = $this->geographicCity($region, 'Test city');
        $other = $this->geographicRegion('LT', 'LT-OTHER-DISCOVERY', 'Other county');
        $otherCity = $this->geographicCity($other, 'Other city');
        $location = ['country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id];
        $company = $this->employer()->company;
        $company->forceFill(['verified_at' => now()])->save();
        $open = JobListing::factory()->published()->for($company)->create(['country' => null, 'city' => $city->name]);
        $open->jobFormDetails()->create(['data' => ['location' => $location]]);
        $legacy = JobListing::factory()->published()->for($company)->create(['country' => 'LT', 'city' => $city->name]);
        $outside = JobListing::factory()->published()->create(['country' => null, 'city' => $otherCity->name]);
        $outside->jobFormDetails()->create(['data' => ['location' => ['country' => 'LT', 'region_id' => $other->id, 'city_id' => $otherCity->id]]]);

        $this->getJson(self::API.'countries')->assertOk()->assertJsonPath('data.children.0.id', (int) $region->country_id)
            ->assertJsonPath('data.children.0.jobs_count', 3);
        $this->getJson(self::API.'countries/'.$region->country_id)->assertOk()->assertJsonCount(2, 'data.children')
            ->assertJsonCount(2, 'data.cities')->assertJsonPath('data.jobs_count', 3);
        $this->getJson(self::API.'regions/'.$region->id)->assertOk()->assertJsonCount(1, 'data.children')
            ->assertJsonPath('data.children.0.id', $city->id)->assertJsonPath('data.children.0.jobs_count', 2)->assertJsonPath('data.jobs_count', 1)
            ->assertJsonMissing(['id' => $otherCity->id]);
        $detail = $this->getJson(self::API.'cities/'.$city->id)->assertOk()
            ->assertJsonPath('data.hierarchy.1.id', $region->id)
            ->assertJsonPath('data.jobs_count', 2)->assertJsonPath('data.companies.0.verified', true)
            ->assertJsonMissingPath('data.companies.0.email')->assertJsonMissingPath('data.companies.0.verified_at')
            ->json('data');
        $jobs = $this->getJson('/api/v1/public/jobs?'.http_build_query($detail['filters']))->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$open->id, $legacy->id], array_column($jobs, 'id'));
        $this->geographicCity($other, $city->name);
        $this->getJson(self::API.'regions/'.$region->id)->assertOk()->assertJsonPath('data.children.0.jobs_count', 1);
        $this->getJson(self::API.'cities/'.$city->id)->assertOk()->assertJsonPath('data.jobs_count', 1);
        $region->forceFill(['is_active' => false])->save();
        $this->getJson(self::API.'cities/'.$city->id)->assertNotFound();
    }

    public function test_language_filter_matches_all_selected_codes_even_at_the_end_of_a_long_list(): void
    {
        $codes = array_map(fn (string $suffix) => 'zz'.$suffix, range('a', 'z'));
        foreach ($codes as $code) {
            ReferenceEntry::query()->forceCreate(['kind' => 'languages', 'code' => $code, 'name' => $code, 'active' => true]);
        }
        $languages = array_map(fn (string $code) => ['level' => 'C1', 'language' => $code, 'required' => true], $codes);
        $target = JobListing::factory()->published()->create();
        $target->jobFormDetails()->create(['data' => ['languages' => $languages]]);
        $languages[25] = ['level' => 'zzz', 'language' => 'en'];
        JobListing::factory()->published()->create()->jobFormDetails()->create(['data' => ['languages' => $languages]]);
        $this->getJson('/api/v1/public/jobs?'.http_build_query(['languages' => $codes]))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $target->id);
        $this->getJson('/api/v1/public/jobs?'.http_build_query(['languages' => [...$codes, 'zza']]))
            ->assertUnprocessable();
    }

    public function test_skill_counts_include_registry_free_records_and_exclude_disabled_skills_and_hidden_jobs(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = Category::factory()->create();
        $plain = Skill::factory()->create(['name' => 'Legacy skill']);
        $localized = Skill::factory()->create(['name' => 'Localized skill']);
        $disabled = Skill::factory()->create(['name' => 'Disabled skill']);
        $catalog->write('skills', $localized->id, ['labels' => ['lt' => 'Specialus įgūdis']]);
        $catalog->write('skills', $disabled->id, ['active' => false]);

        $jobs = JobListing::factory()->published()->count(2)->for($category)->create();
        $jobs[0]->skills()->attach([$plain->id, $localized->id, $disabled->id]);
        $jobs[1]->skills()->attach([$plain->id, $disabled->id]);
        JobListing::factory()->published()->for($category)->create(['paused_at' => now()])
            ->skills()->attach($localized->id);
        JobListing::factory()->published()->create()->skills()->attach($localized->id);

        $this->getJson(self::API.'categories/'.$category->id, ['Accept-Language' => 'lt'])
            ->assertOk()->assertJsonCount(2, 'data.skills')
            ->assertJsonPath('data.skills.0.id', $plain->id)->assertJsonPath('data.skills.1.name', 'Specialus įgūdis')
            ->assertJsonMissingPath('data.skills.0.jobs_count');
        $discovery = app(PublicJobDiscovery::class);
        $kind = JobDiscoveryKind::Categories;
        $context = $discovery->context($kind, $category->id);
        $this->assertSame([2, 1], $discovery->page($kind, $context, 1)['skills']->pluck('jobs_count')->all());
    }

    public function test_locations_without_geocoded_openings_offer_active_places_and_keep_empty_pages_out_of_search(): void
    {
        $this->withoutVite();
        $region = $this->geographicRegion('LT', 'LT-FALLBACK', 'Office county');
        $city = $this->geographicCity($region, 'Office town');
        foreach (range(1, 24) as $number) {
            $this->geographicCity($region, 'Settlement '.$number);
        }
        $this->geographicRegion('LT', 'LT-INACTIVE', 'Disabled district')->update(['is_active' => false]);
        $country = $region->country;
        JobListing::factory()->published()->create(['country' => null, 'city' => null]);
        $this->actingAs($this->seeker());

        $this->getJson(self::API.'countries')->assertOk()->assertJsonFragment(['country_code' => 'LT']);
        $this->getJson(self::API.'countries/'.$country->id)->assertOk()
            ->assertJsonFragment(['name' => 'Office county'])->assertJsonMissing(['name' => 'Disabled district']);
        $this->getJson(self::API.'regions/'.$region->id)->assertOk()
            ->assertJsonFragment(['name' => 'Office town'])->assertJsonPath('data.jobs_count', 0)
            ->assertJsonCount(0, 'data.latest_jobs')->assertJsonPath('data.last_page', 2);
        $this->getJson(self::API.'cities/'.$city->id)->assertOk()
            ->assertJsonPath('data.jobs_count', 0)->assertJsonPath('data.last_page', 1);
        $this->get('/job-locations/countries/'.$country->id.'?lang=en')->assertOk()
            ->assertSee('noindex')->assertSee('/job-locations/regions/'.$region->id)->assertSee('Office county');
        $this->get('/job-locations/cities/'.$city->id)->assertOk()->assertSee('noindex')->assertDontSee('rel="next"', false);
    }

    public function test_metadata_uses_real_locale_urls_and_excludes_empty_pages_from_indexing(): void
    {
        $this->withoutVite();
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $country->update(['labels' => ['lt' => 'Lietuva']]);
        JobListing::factory()->published()->create(['country' => 'LT']);
        $path = '/job-locations/countries/'.$country->id;
        $this->get($path.'?lang=lt', ['Accept-Language' => 'en'])->assertOk()
            ->assertHeader('Content-Language', 'lt')
            ->assertSee('<title>Lietuva', false)
            ->assertSee('rel="canonical" href="'.url($path).'/_/lang/lt"', false)
            ->assertSee('hreflang="en" href="'.url($path).'/_/lang/en"', false)
            ->assertSee('hreflang="x-default" href="'.url($path).'"', false)
            ->assertDontSee('noindex');
        $this->get($path.'?page=2')->assertNotFound()->assertSee('noindex');
        $this->get($path.'9999')->assertNotFound()->assertSee('noindex');
        $empty = Category::factory()->create();
        $this->get('/job-categories/categories/'.$empty->id)->assertOk()->assertSee('noindex');
        $this->getJson(self::API.'regions')->assertNotFound();
        $this->getJson(self::API.'countries?page=0')->assertUnprocessable();
    }

    public function test_a_country_without_regions_paginates_direct_cities(): void
    {
        $country = Country::factory()->create(['code' => 'XY', 'allows_direct_cities' => true]);
        $city = City::factory()->directlyIn($country)->create();
        $job = JobListing::factory()->published()->create(['country' => 'XY', 'city' => $city->name]);

        $this->getJson(self::API.'countries/'.$country->id)->assertOk()
            ->assertJsonPath('data.children_kind', 'cities')
            ->assertJsonPath('data.children.0.id', $city->id)
            ->assertJsonPath('data.children.0.jobs_count', 1)
            ->assertJsonCount(0, 'data.cities');
        $this->getJson(self::API.'cities/'.$city->id)->assertOk()
            ->assertJsonCount(2, 'data.hierarchy')
            ->assertJsonPath('data.filters.country_code', 'XY')
            ->assertJsonPath('data.latest_jobs.0.id', $job->id);
    }

    public function test_facets_preserve_registry_visibility_counts_and_order(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $category = Category::factory()->create(['name' => 'Unregistered category']);
        $localized = Category::factory()->create();
        $hidden = Category::factory()->create();
        $catalog->write('categories', $localized->id, ['labels' => ['lt' => 'Programavimas']]);
        $catalog->write('categories', $hidden->id, ['active' => false]);
        $visibleSkill = Skill::factory()->create();
        $hiddenSkill = Skill::factory()->create();
        $catalog->write('skills', $hiddenSkill->id, ['active' => false]);
        $company = $this->employer()->company;
        $other = JobListing::factory()->published()->for($category)->create(['country' => 'LV']);
        $other->skills()->attach($visibleSkill);

        foreach ([$category, $localized, $hidden] as $entry) {
            $job = JobListing::factory()->published()->for($entry)->for($company)->create(['country' => 'LT']);
            $job->skills()->attach([$visibleSkill->id, $hiddenSkill->id]);
        }

        $path = self::API.'countries/'.$country->id;
        $this->getJson($path, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonPath('data.categories.0.id', $category->id)
            ->assertJsonPath('data.categories.0.jobs_count', 1)
            ->assertJsonPath('data.categories.1.name', 'Programavimas')
            ->assertJsonPath('data.categories.1.jobs_count', 1)
            ->assertJsonCount(1, 'data.companies')
            ->assertJsonPath('data.companies.0.jobs_count', 3);

        $this->getJson(self::API.'categories/'.$category->id)->assertOk()
            ->assertJsonCount(1, 'data.skills')
            ->assertJsonPath('data.skills.0.id', $visibleSkill->id);
    }

    public function test_discovery_omits_jobs_and_company_facets_of_blocked_or_deleted_owners(): void
    {
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $category = Category::factory()->create();
        $visible = JobListing::factory()->published()->for($category)->create(['country' => 'LT']);

        foreach (['blocked_at', 'account_deleted_at'] as $state) {
            $job = JobListing::factory()->published()->for($category)->create(['country' => 'LT']);
            $job->company->user->forceFill([$state => now()])->save();
        }

        $this->getJson(self::API.'countries/'.$country->id)->assertOk()
            ->assertJsonPath('data.jobs_count', 1)->assertJsonCount(1, 'data.latest_jobs')
            ->assertJsonPath('data.latest_jobs.0.id', $visible->id)
            ->assertJsonCount(1, 'data.companies')->assertJsonPath('data.companies.0.id', $visible->company_id);
        $this->getJson(self::API.'categories/'.$category->id)->assertOk()
            ->assertJsonPath('data.jobs_count', 1)->assertJsonCount(1, 'data.latest_jobs');
        $this->getJson('/api/v1/public/jobs?'.http_build_query(['country_code' => 'LT', 'category_id' => $category->id]))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_directory_paginates_without_fetching_one_query_per_category(): void
    {
        JobListing::factory()->published()->count(26)->create();
        app(ManagedLanguage::class)->clearFallbackCache();
        $this->getJson(self::API.'categories')->assertOk();
        DB::enableQueryLog();
        $first = $this->getJson(self::API.'categories')->assertOk()->assertJsonCount(24, 'data.children')->assertJsonPath('data.last_page', 2);
        $firstQueries = count(DB::getQueryLog());
        DB::flushQueryLog();
        $second = $this->getJson(self::API.'categories?page=2')->assertOk()->assertJsonCount(2, 'data.children')->assertJsonPath('data.page', 2);
        $secondQueries = count(DB::getQueryLog());

        $this->assertLessThanOrEqual(10, $firstQueries);
        $this->assertSame($firstQueries, $secondQueries);
        $this->assertSame([], array_intersect(array_column($first->json('data.children'), 'id'), array_column($second->json('data.children'), 'id')));
    }
}
