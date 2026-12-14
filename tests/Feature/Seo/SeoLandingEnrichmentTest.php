<?php

namespace Tests\Feature\Seo;

use App\Enums\Jobs\JobStatus;
use App\Enums\Moderation\ModerationStatus;
use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Seo\PublishedLandingJobs;
use App\Queries\Seo\PublishedLandingMetrics;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\PageAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SeoLandingEnrichmentTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/seo/landings';

    public function test_approved_city_and_profession_landing_uses_eligible_jobs_and_comparable_public_salaries(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->admin()->create());
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $region = Region::factory()->for($country)->create(['name' => 'Enrichment County']);
        $city = City::factory()->for($region)->create(['name' => 'Vilnius']);
        $otherCity = City::factory()->for($region)->create(['name' => 'Other city']);
        $location = ['country' => $country->code, 'region_id' => $region->id, 'city_id' => $city->id];
        $category = Category::factory()->create(['name' => 'Systems engineering']);
        $references = app(ReferenceCatalog::class);
        $parent = $references->write('categories', $category->id, ['active' => true]);
        $profession = $references->write('professions', null, ['name' => 'Network Engineer', 'parent_id' => $parent->registry_id]);
        $employers = Company::factory()->count(3)->create();
        $salary = ['visible' => true, 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross', 'min' => 99999, 'max' => 99999];

        for ($i = 1; $i <= 11; $i++) {
            $offer = match ($i) {
                6, 8 => [...$salary, 'basis' => 'net'],
                7 => [...$salary, 'visible' => false],
                9 => [...$salary, 'currency' => 'USD'],
                10 => [...$salary, 'period' => 'yearly'],
                11 => [...$salary, 'min' => null],
                default => [...$salary, 'min' => 1000 * $i, 'max' => 1000 * $i + 500],
            };
            $this->postJob($category, $employers[($i - 1) % 3], 'Network Engineer '.$i,
                ['location' => $location, 'salary' => $offer], ['published_at' => now()->subMinutes($i)]);
        }

        $this->postJob($category, $employers[0], 'Network Engineer wrong city', ['location' => [...$location, 'city_id' => $otherCity->id], 'salary' => $salary]);
        $this->postJob($category, $employers[0], 'Unrelated profession', ['location' => $location, 'salary' => $salary]);
        $this->postJob($category, $employers[0], 'Network Engineer expired', ['location' => $location, 'salary' => $salary], ['expires_at' => now()->subDay()]);
        $this->postJob($category, $employers[0], 'Network Engineer closed', ['location' => $location, 'salary' => $salary], ['status' => JobStatus::Closed]);
        $this->postJob($category, $employers[0], 'Network Engineer rejected', ['location' => $location, 'salary' => $salary], ['moderation_status' => ModerationStatus::Rejected]);
        $this->postJob($category, $employers[0], 'Network Engineer due date passed',
            ['location' => $location, 'salary' => $salary, 'conditions' => ['application_deadline' => now()->subDay()->toAtomString()]]);
        $this->postJob($category, $employers[0], 'Network Engineer invalid application',
            ['location' => $location, 'salary' => $salary, 'application' => ['method' => 'external', 'external_url' => 'broken']]);
        $deleted = Company::factory()->for(User::factory()->employer()->state(['account_deleted_at' => now()]), 'user')->create(['name' => 'Hidden deleted employer']);
        $blocked = Company::factory()->for(User::factory()->employer()->state(['blocked_at' => now()]), 'user')->create(['name' => 'Hidden blocked employer']);
        $this->postJob($category, $deleted, 'Network Engineer deleted', ['location' => $location, 'salary' => $salary]);
        $this->postJob($category, $blocked, 'Network Engineer blocked', ['location' => $location, 'salary' => $salary]);

        $filters = ['country_code' => $country->code, 'region_id' => $region->id, 'city_id' => $city->id, 'profession_id' => $profession->id];
        $payload = $this->landing('/jobs?'.http_build_query($filters));
        $id = $this->postJson(self::API, $payload)->assertCreated()->json('data.id');
        $this->postJson(self::API.'/'.$id.'/publish', ['version' => 1, 'approved' => true])->assertOk();
        $this->postJson(self::API, [...$payload, 'slug' => 'invalid-location', 'search_path' => '/jobs?city_id='.$city->id])
            ->assertUnprocessable()->assertJsonValidationErrors('search_path');
        $this->postJson(self::API, [...$payload, 'slug' => 'duplicate-filter', 'search_path' => '/jobs?work_mode=remote&work_mode=hybrid'])
            ->assertUnprocessable()->assertJsonValidationErrors('search_path');
        $this->postJson(self::API, [...$payload, 'slug' => 'array-filter', 'search_path' => '/jobs?profession_id%5B%5D='.$profession->id])
            ->assertUnprocessable()->assertJsonValidationErrors('search_path');

        $path = '/landing/engineering-vilnius?lang=en';
        $this->get($path, ['User-Agent' => 'Googlebot'])->assertOk()
            ->assertSee($payload['title'])->assertSee($payload['body'])->assertSee(trans_choice('seo.landings.active_count', 11, locale: 'en'))
            ->assertSee('3000.00–3500.00 EUR')->assertSee(trans_choice('seo.landings.salary_sample', 5, locale: 'en'))
            ->assertSee('href="/companies/'.$employers[0]->slug.'/_/lang/en"', false)
            ->assertSee('href="/job-categories/categories/'.$category->id.'/_/lang/en"', false)
            ->assertSee('href="/job-categories/professions/'.$profession->id.'/_/lang/en"', false)
            ->assertSee('href="/job-locations/cities/'.$city->id.'/_/lang/en"', false)
            ->assertSee('/city_id/'.$city->id)->assertSee('/profession_id/'.$profession->id)
            ->assertDontSee('Network Engineer 11')->assertDontSee('Unrelated profession')->assertDontSee('wrong city')
            ->assertDontSee('Network Engineer deleted')->assertDontSee('Network Engineer expired')->assertDontSee('Network Engineer rejected')
            ->assertDontSee('Network Engineer due date passed')->assertDontSee('Network Engineer invalid application')
            ->assertDontSee('Hidden deleted employer')->assertDontSee('Hidden blocked employer')->assertDontSee('99999');
        $this->get('/sitemaps/landing-pages.xml')->assertOk()->assertSee(PageAddress::encode($path));

        $city->update(['is_active' => false]);
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee(trans_choice('seo.landings.active_count', 0, locale: 'en'))
            ->assertDontSee('3000.00–3500.00 EUR')->assertDontSee('Network Engineer 1');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/sitemaps/landing-pages.xml');
    }

    public function test_saved_landing_filters_use_the_same_slices_as_job_search(): void
    {
        $category = Category::factory()->create();
        $company = Company::factory()->create();
        $internship = JobType::factory()->create(['slug' => 'internship']);
        $partTime = JobType::factory()->create(['slug' => 'part-time']);
        $intern = $this->postJob($category, $company, 'Remote training role',
            ['work_format' => 'remote', 'experience_min' => 0], ['job_type_id' => $internship->id, 'country' => 'LT', 'city' => 'Kaunas']);
        $assistant = $this->postJob($category, $company, 'Hybrid assistant role',
            ['work_format' => 'hybrid', 'experience_min' => 2], ['job_type_id' => $partTime->id, 'country' => 'LT', 'city' => 'Vilnius']);
        $office = $this->postJob($category, $company, 'Onsite Vilnius support',
            ['work_format' => 'onsite'], ['country' => 'LT', 'city' => 'Vilnius']);
        $jobs = app(PublishedLandingJobs::class);

        foreach ([
            '/jobs?work_mode=remote&internship=1' => [$intern->id],
            '/jobs?no_experience=1' => [$intern->id],
            '/jobs?work_mode=hybrid&employment_type='.$partTime->id => [$assistant->id],
            '/jobs?work_mode=office' => [$office->id],
            '/jobs?country=LT&city=Vilnius' => [$assistant->id, $office->id],
            '/jobs?internship=0' => [],
            '/jobs?city=Vilnius&search=ignored' => [],
            '/jobs?location=%QQ' => [],
        ] as $path => $expected) {
            $this->assertEqualsCanonicalizing($expected, $jobs->forSearchPath($path)->modelKeys(), $path);
        }
    }

    public function test_landing_counts_every_batch_and_keeps_a_newest_preview(): void
    {
        $this->travelTo(now()->startOfSecond());
        $category = Category::factory()->create();
        $company = Company::factory()->create();
        $type = JobType::factory()->create();
        $listings = JobListing::factory()->for($category)->for($company)->for($type)->published()->count(105)->create();
        $oldest = $listings->last();
        $oldest->update(['published_at' => now()->subDay()]);
        $path = '/jobs?category_id='.$category->id;

        $insights = app(PublishedLandingMetrics::class)->read($path, 'en');

        $this->assertSame(105, $insights->activeCount);
        $this->assertSame($listings->reverse()->skip(1)->take(10)->values()->modelKeys(), $insights->jobs->modelKeys());
        $this->assertEmpty($insights->salaries);
    }

    private function landing(string $searchPath): array
    {
        return [
            'locale' => 'en', 'slug' => 'engineering-vilnius', 'title' => 'Engineering openings in Vilnius',
            'summary' => 'Find advertised systems and networking positions in Vilnius.',
            'body' => 'Compare on-call arrangements and certifications before applying. Read each employer’s application instructions and review whether the offered working arrangements meet your needs.',
            'search_path' => $searchPath, 'indexable' => true,
        ];
    }

    private function postJob(Category $category, Company $company, string $title, array $data, array $attributes = []): JobListing
    {
        $job = JobListing::factory()->published()->for($category)->for($company)->create(['title' => $title, ...$attributes]);
        $job->jobFormDetails()->create(['data' => $data]);

        return $job;
    }
}
