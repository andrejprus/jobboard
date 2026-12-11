<?php

namespace Tests\Feature\Companies;

use App\Data\Companies\PublicCompanyFilters;
use App\Enums\Jobs\JobStatus;
use App\Http\Resources\Companies\Public\CompanyListResource;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Queries\Companies\CompanyCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicCompanyDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/public/companies';

    public function test_directory_combines_filters_and_exposes_only_public_profile_fields(): void
    {
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $country->update(['labels' => ['lt' => 'Lietuva']]);
        $industry = $this->industry('directory-technology', ['lt' => 'Technologijos']);
        $otherIndustry = $this->industry('directory-hospitality');
        $target = Company::factory()->create(['name' => 'Aster Technology']);
        $target->forceFill(['verified_at' => now()])->save();
        $other = Company::factory()->create(['name' => 'Aster Hospitality']);
        $other->forceFill(['verified_at' => now()])->save();
        $unverified = Company::factory()->create(['name' => 'Aster Studio']);

        foreach ([$target, $unverified, $other] as $company) {
            CompanyProfile::factory()->for($company)->create([
                'country_code' => $country->code,
                'industry_id' => $company->is($other) ? $otherIndustry : $industry,
                'short_description' => 'Public description',
                'size' => '51–200',
                'registration_number' => 'Private registration',
                'legal_address' => 'Private address',
                'email' => 'private-office@example.test',
            ]);
        }

        JobListing::factory()->published()->for($target)->create();
        JobListing::factory()->published()->for($target)->create(['expires_at' => now()->subDay()]);
        JobListing::factory()->for($target)->create(['status' => JobStatus::Closed]);
        JobListing::factory()->draft()->for($target)->create();
        JobListing::factory()->published()->for($unverified)->create();
        JobListing::factory()->published()->for($other)->create();

        $filters = http_build_query([
            'q' => 'Aster', 'country_code' => 'lt', 'industry_id' => $industry,
            'size' => '51–200', 'verified' => 1, 'has_jobs' => 1,
        ]);
        $this->getJson(self::URL.'?'.$filters, ['Accept-Language' => 'lt'])
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $target->id)
            ->assertJsonPath('data.0.verified', true)
            ->assertJsonPath('data.0.jobs_count', 1)
            ->assertJsonPath('data.0.directory', [
                'short_description' => 'Public description', 'industry' => 'Technologijos',
                'size' => '51–200', 'country_code' => 'LT', 'country' => 'Lietuva',
            ])
            ->assertDontSee('Private registration')->assertDontSee('Private address')
            ->assertDontSee('private-office@example.test');
    }

    public function test_lookups_and_legacy_routes_keep_their_contracts_for_companies_without_profiles(): void
    {
        $first = Company::factory()->create(['name' => 'Directory Alpha']);
        $second = Company::factory()->create(['name' => 'Directory Beta']);
        JobListing::factory()->draft()->for($first)->create();
        JobListing::factory()->published()->for($second)->create();

        $this->getJson(self::URL.'?q=Directory&has_jobs=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.0.directory', null);
        $this->getJson(self::URL.'?id='.$first->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('data.0.jobs_count', 0);
        $this->getJson('/api/companies')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.directory');
        $this->getJson(self::URL.'/'.$first->slug)->assertOk()
            ->assertJsonMissingPath('data.directory');
    }

    public function test_invalid_inactive_and_unrelated_filters_are_rejected(): void
    {
        Country::factory()->create(['code' => 'QQ', 'is_active' => false]);
        $industry = $this->industry('retired', active: false);
        $this->getJson(self::URL.'?country_code=QQ&industry_id='.$industry.'&verified=invalid&has_jobs[]=1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['country_code', 'industry_id', 'verified', 'has_jobs']);
        $this->getJson(self::URL.'?size='.str_repeat('x', 101).'&page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['size', 'page']);
    }

    public function test_filtered_pages_are_bounded_and_keep_the_filters_in_pagination_links(): void
    {
        $companies = Company::factory()->count(16)->create(['name' => 'Directory Team']);
        Company::factory()->create(['name' => 'Other Team']);

        $page = $this->getJson(self::URL.'?q=Directory&verified=0&has_jobs=0')->assertOk()
            ->assertJsonCount(15, 'data')->assertJsonPath('meta.total', 16)->assertJsonPath('meta.last_page', 2);
        $next = $page->json('links.next');
        self::assertStringContainsString('q=Directory', $next);
        $this->getJson($next)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $companies->last()->id);
    }

    public function test_directory_queries_remain_bounded_when_a_page_fills(): void
    {
        $catalog = app(CompanyCatalog::class);
        $filters = new PublicCompanyFilters('Budget Fixture', null, null, null, null, false, false);

        $queryCount = null;
        foreach ([1 => 1, 15 => 15] as $create => $pageSize) {
            Company::factory()->count($create)->has(CompanyProfile::factory(), 'publicProfile')
                ->create(['name' => 'Budget Fixture']);

            DB::enableQueryLog();
            try {
                $page = $catalog->paginateDirectory(1, $filters);
                $data = CompanyListResource::collection($page)->resolve();
                self::assertCount($pageSize, $data);
                $current = count(DB::getQueryLog());
                $queryCount ??= $current;
                self::assertSame($queryCount, $current);
                self::assertLessThanOrEqual(8, $current);
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    private function industry(string $code, array $labels = [], bool $active = true): int
    {
        return ReferenceEntry::query()->insertGetId([
            'kind' => 'industries', 'code' => $code, 'name' => ucfirst($code),
            'labels' => json_encode($labels), 'active' => $active, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
