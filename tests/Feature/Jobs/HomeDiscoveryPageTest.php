<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\Country;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Localization\TranslationVersion;
use App\Models\Settings\PlatformSetting;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\PageAddress;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class HomeDiscoveryPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
    }

    public function test_home_links_to_localized_filtered_jobs_with_indexable_counts_before_javascript(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Energy & climate']);
        $role = $catalog->write('professions', null, [
            'name' => 'Energy analyst', 'parent_id' => $category->registry_id,
            'labels' => ['en' => 'Power systems analyst', 'lt' => 'Energetikos analitikas'],
        ]);
        $attributes = ['category_id' => $category->id, 'country' => 'LT', 'city' => 'Šiauliai'];
        $recent = JobListing::factory()->published()->create($attributes + ['title' => 'Grid analyst']);
        $recent->jobFormDetails()->create(['data' => [
            'profession_id' => $role->id, 'work_format' => 'remote',
            'salary' => ['min' => '1600', 'currency' => 'EUR', 'period' => 'monthly', 'visible' => true],
        ]]);
        JobListing::factory()->published()->create($attributes + ['published_at' => now()->subDays(3), 'title' => 'Energy auditor']);
        $future = JobListing::factory()->published()->create($attributes + ['title' => 'Scheduled vacancy', 'published_at' => now()->addDay()]);
        $future->jobFormDetails()->create(['data' => ['profession_id' => $role->id, 'work_format' => 'remote']]);

        $page = $this->home('/?lang=en');
        $this->assertStringNotContainsString($future->title, $page->querySelector('main')->textContent);
        $this->assertSame('Search filters', $page->querySelector('main .home-quick-links')->getAttribute('aria-label'));
        $expected = [
            'published_within=1' => ['Last 24 hours', 1],
            'published_within=7' => ['Last 7 days', 2],
            'has_salary=1' => ['With salary', 1],
            'work_mode=remote' => ['Remote', 1],
            'category_id='.$category->id => ['Energy & climate', 2],
            'profession_id='.$role->id => ['Power systems analyst', 1],
            'city='.rawurlencode('Šiauliai').'&country=LT' => ['Šiauliai', 2],
        ];
        $links = $page->querySelectorAll('main .home-quick-links a, main .home-directories a');
        $this->assertCount(count($expected), $links);
        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            $this->assertStringNotContainsString('?', $href);
            $internal = PageAddress::decode($href);
            $this->assertSame('/jobs', parse_url($internal, PHP_URL_PATH));
            parse_str(parse_url($internal, PHP_URL_QUERY), $params);
            $this->assertSame('en', $params['lang']);
            unset($params['lang']);
            $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
            $this->assertArrayHasKey($query, $expected);
            [$label, $count] = $expected[$query];
            unset($expected[$query]);
            $this->assertStringContainsString($label, $link->textContent);
            $this->assertSame((string) $count, trim($link->querySelector('strong')->textContent));
            $this->assertStringContainsString($count.' open vacancies', $link->textContent);
            $this->assertNotNull($link->querySelector('svg > *'), $href);
            $this->get($href)->assertOk()->assertHeader('Content-Language', 'en')->assertSeeText($recent->title);
        }

        $translated = $this->home('/?lang=lt');
        $this->assertStringContainsString('Energetikos analitikas', $translated->querySelector('#home-professions + ul')->textContent);
        $this->assertStringContainsString('Per paskutines 24 valandas', $translated->querySelector('main .home-quick-links')->textContent);
    }

    public function test_home_lists_ten_distinct_links_in_each_directory_in_html_and_api(): void
    {
        $catalog = app(ReferenceCatalog::class);
        foreach (range(1, 12) as $index) {
            $category = $catalog->write('categories', null, ['name' => 'Sector '.$index]);
            $role = $catalog->write('professions', null, ['name' => 'Specialist '.$index, 'parent_id' => $category->registry_id]);
            $job = JobListing::factory()->published()->create([
                'category_id' => $category->id, 'country' => 'LT', 'city' => 'Town '.$index,
            ]);
            $job->jobFormDetails()->create(['data' => ['profession_id' => $role->id]]);
        }

        $page = $this->home('/?lang=en');
        $api = $this->getJson('/api/v1/public/home')->assertOk();
        foreach (['categories' => 'categories', 'professions' => 'popular_professions', 'cities' => 'cities'] as $id => $field) {
            $links = $page->querySelectorAll('main #home-'.$id.' + ul a');
            $urls = [];
            foreach ($links as $link) {
                $urls[] = $link->getAttribute('href');
            }
            $this->assertCount(10, $links, $id);
            $this->assertCount(10, array_unique($urls), $id);
            $api->assertJsonCount(10, 'data.'.$field);
        }
    }

    public function test_home_respects_platform_visibility_without_removing_city_links_or_job_results(): void
    {
        $job = JobListing::factory()->published()->create(['country' => 'LT', 'city' => 'Kaunas']);
        $job->jobFormDetails()->create(['data' => [
            'salary' => ['min' => '1600', 'currency' => 'EUR', 'period' => 'monthly', 'visible' => true],
        ]]);
        $visible = $this->home('/');
        $this->assertNotNull($visible->querySelector('main a[href="/companies/'.$job->company->slug.'"]'));
        $this->assertNotNull($visible->querySelector('main a[href="/jobs/_/has_salary/1"]'));
        $this->assertNull($visible->querySelector('main a[href="/jobs/_/work_mode/remote"]'));
        foreach (['ui_home_categories', 'ui_home_companies', 'ui_search_salary'] as $setting) {
            PlatformSetting::set($setting, false);
        }
        $page = $this->home('/');
        $this->assertNull($page->querySelector('main #home-categories, main a[href*="category_id="], main a[href*="has_salary="]'));
        $this->assertNull($page->querySelector('main a[href="/companies/'.$job->company->slug.'"]'));
        $this->assertCount(2, $page->querySelectorAll('main .home-quick-links a'));
        $this->assertNotNull($page->querySelector('main a[href="/jobs/_/city/Kaunas/country/LT"]'));
        $this->assertNotNull($page->querySelector('main a[href="/jobs/'.$job->slug.'"]'));
    }

    public function test_partner_city_uses_the_geography_path_and_reaches_the_matching_vacancy(): void
    {
        if (! Country::query()->where('code', 'LV')->exists()) {
            Country::factory()->create(['code' => 'LV', 'is_active' => true]);
        }
        $city = $this->geographicCity($this->geographicRegion('LV', 'LV-RIX', 'Rīga'), 'Rīga');
        PartnerVacancy::query()->forceCreate([
            'feed' => PartnerFeed::Nva, 'number' => '190', 'original_id' => '190', 'generation' => (string) Str::uuid(),
            'title' => 'Riga town planner', 'listed' => true, 'country_id' => $city->country_id,
            'region_id' => $city->region_id, 'city_id' => $city->id, 'location' => $city->name,
            'published_on' => now()->subDay()->toDateString(), 'expires_on' => now()->addDays(3)->toDateString(),
        ]);
        $link = $this->home('/?lang=en')->querySelector('main #home-cities + ul a');
        $href = $link->getAttribute('href');
        $this->assertSame('/jobs/_/country_code/LV/region_id/'.$city->region_id.'/city_id/'.$city->id.'/lang/en', $href);
        $this->assertStringContainsString('Rīga', $link->textContent);
        $this->assertSame('1', trim($link->querySelector('strong')->textContent));
        $this->get($href)->assertOk()->assertSeeText('Riga town planner');
    }

    public function test_empty_home_omits_empty_quick_links_and_directories(): void
    {
        JobListing::factory()->draft()->create();
        $page = $this->home('/');
        $this->assertNull($page->querySelector('main .home-directories'));
        $this->assertNull($page->querySelector('main .home-quick-links'));
        $this->assertNotNull($page->querySelector('main a[href="/jobs"]'));
    }

    public function test_published_labels_apply_to_visitors_and_signed_in_readers(): void
    {
        JobListing::factory()->published()->create()->jobFormDetails()->create(['data' => ['work_format' => 'remote']]);
        TranslationVersion::query()->create([
            'locale' => 'lt', 'version' => 1,
            'entries' => [
                'home.search.filters' => 'Greita paieška', 'jobs.card.remote' => 'Darbas nuotoliu',
                'home.jobsCount' => 'Skelbimų skaičius {value1}',
            ],
        ]);
        $guest = $this->home('/?lang=lt');
        $this->actingAs($this->seeker());
        foreach ([$guest, $this->home('/?lang=lt')] as $page) {
            $this->assertSame('Praktiniai patarimai', $page->querySelector('#home-guides')->textContent);
            $this->assertCount(2, $page->querySelectorAll('main .home-guides article.home-tip'));
            $this->assertSame('Atverti dažniausiai užduodamus klausimus', trim($page->querySelector('.home-guides-faq a')->textContent));
            $this->assertSame('/faq', parse_url(PageAddress::decode($page->querySelector('.home-guides-faq a')->getAttribute('href')), PHP_URL_PATH));
            $quick = $page->querySelector('main .home-quick-links');
            $this->assertSame('Greita paieška', $quick->getAttribute('aria-label'));
            $remote = $quick->querySelector('a[href="/jobs/_/work_mode/remote/lang/lt"]');
            $this->assertStringContainsString('Darbas nuotoliu', $remote->textContent);
            $this->assertSame('Skelbimų skaičius 1', trim($remote->querySelector('.sr-only')->textContent));
        }
    }

    private function home(string $path): HTMLDocument
    {
        return HTMLDocument::createFromString($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR, 'UTF-8');
    }
}
