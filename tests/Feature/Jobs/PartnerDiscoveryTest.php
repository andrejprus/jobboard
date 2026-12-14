<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Queries\Jobs\ExternalVacancyCounts;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\PageAddress;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PartnerDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/job-discovery/';

    private City $riga;

    private City $lund;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now()->parse('2026-12-13 12:00:00 UTC'));
        foreach (PartnerFeed::cases() as $feed) {
            if (! Country::query()->where('code', $feed->value)->exists()) {
                Country::factory()->create(['code' => $feed->value, 'is_active' => true]);
            }
        }
        $this->riga = $this->geographicCity($this->geographicRegion('LV', 'LV-RIX', 'Rīga'), 'Rīga');
        $this->lund = $this->geographicCity($this->geographicRegion('SE', 'SE-M', 'Skåne län'), 'Lund');
    }

    private function offer(City $city, int $number, array $fields = []): PartnerVacancy
    {
        $feed = PartnerFeed::from($city->country->code);

        return PartnerVacancy::query()->forceCreate($fields + [
            'feed' => $feed, 'number' => (string) $number, 'original_id' => (string) $number,
            'generation' => (string) Str::uuid(), 'title' => 'Discovery offer '.$number, 'listed' => true,
            'country_id' => $city->country_id, 'region_id' => $city->region_id, 'city_id' => $city->id,
            'location' => $city->name, 'published_on' => '2026-12-13', 'expires_on' => '2026-12-13',
        ]);
    }

    private function assertSearchMatches(string $path, int $local, array $numbers): array
    {
        $detail = $this->getJson(self::API.$path)->assertOk()
            ->assertJsonPath('data.jobs_count', $local + count($numbers))
            ->assertJsonPath('data.partners.total', count($numbers))
            ->assertJsonCount($local, 'data.latest_jobs')->json('data');
        $search = $this->getJson('/api/v1/public/jobs?'.http_build_query($detail['filters']))->assertOk()
            ->assertJsonPath('meta.total', $local)->assertJsonPath('partners.total', count($numbers))
            ->assertJsonMissingPath('uzt')->json('partners');
        $this->assertEqualsCanonicalizing($numbers, array_column($search['data'], 'number'), $path);
        $this->assertSame($search['data'], $detail['partners']['data'], $path);

        return $detail;
    }

    public function test_geography_keeps_partner_only_branches_and_matches_public_search_at_each_level(): void
    {
        $city = $this->riga;
        $this->offer($city, 101);
        $this->offer($city, 102, ['city_id' => null, 'location' => null]);
        $this->offer($city, 103, ['region_id' => null, 'city_id' => null, 'location' => null]);
        $this->offer($city, 104, ['listed' => false]);
        $this->offer($city, 105, ['published_on' => '2026-12-12', 'expires_on' => '2026-12-12']);
        $this->offer($city, 106, ['published_on' => '2026-12-14', 'expires_on' => '2026-12-15']);
        $this->offer($this->lund, 201);
        $local = JobListing::factory()->published()->create(['country' => 'LV', 'city' => $city->name]);
        $local->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LV', 'region_id' => $city->region_id, 'city_id' => $city->id,
        ]]]);

        foreach (['countries', 'countries?directory=1'] as $directory) {
            $countries = $this->getJson(self::API.$directory)->assertOk()->json('data.children');
            $counts = array_column($countries, 'jobs_count', 'country_code');
            $this->assertSame(4, $counts['LV'] ?? null, $directory);
            $this->assertSame(1, $counts['SE'] ?? null, $directory);
        }
        $country = $this->assertSearchMatches('countries/'.$city->country_id, 1, ['101', '102', '103']);
        $this->assertSame(3, $country['children'][0]['jobs_count']);
        $this->assertSame(2, $country['cities'][0]['jobs_count']);
        foreach (['', '?directory=1'] as $query) {
            $region = $this->assertSearchMatches('regions/'.$city->region_id.$query, 1, ['101', '102']);
            $this->assertSame(2, $region['children'][0]['jobs_count']);
        }
        $this->assertSearchMatches('cities/'.$city->id, 1, ['101']);

        $foreign = $this->assertSearchMatches('countries/'.$this->lund->country_id, 0, ['201']);
        $this->assertSame(1, $foreign['children'][0]['jobs_count']);
        $this->assertSame(1, $foreign['cities'][0]['jobs_count']);
        $this->assertSearchMatches('regions/'.$this->lund->region_id, 0, ['201']);
        $this->assertSearchMatches('cities/'.$this->lund->id, 0, ['201']);
        $this->lund->update(['is_active' => false]);
        $this->getJson(self::API.'cities/'.$this->lund->id)->assertNotFound();
    }

    public function test_locations_list_every_category_with_active_jobs_and_preserve_geography_in_first_html(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $city = $this->lund;
        $ids = [];
        foreach (range(1, 11) as $i) {
            $id = $catalog->write('categories', null, ['name' => 'Sector '.$i])->id;
            $this->offer($city, 500 + $i, ['category_id' => $id]);
            $ids[] = $id;
        }
        $this->offer($city, 601, ['category_id' => $ids[10]]);
        $other = $catalog->write('categories', null, ['name' => 'Elsewhere'])->id;
        $this->offer($this->riga, 602, ['category_id' => $other]);
        $this->offer($city, 603, ['category_id' => $other, 'listed' => false]);

        foreach (['countries/'.$city->country_id, 'regions/'.$city->region_id, 'cities/'.$city->id] as $path) {
            $result = $this->getJson(self::API.$path)->assertOk()->json('data');
            $this->assertEqualsCanonicalizing($ids, array_column($result['categories'], 'id'));
            $this->assertSame($ids[10], $result['categories'][0]['id']);
            $this->assertSame(2, $result['categories'][0]['jobs_count']);
            $body = $this->get('/job-locations/'.$path.'?lang=lt')->assertOk()->getContent();
            $links = HTMLDocument::createFromString($body, LIBXML_NOERROR, 'UTF-8')
                ->querySelectorAll('main .location-categories a');
            $this->assertCount(count($ids), $links);
            foreach ($links as $index => $link) {
                $uri = PageAddress::decode($link->getAttribute('href'));
                $this->assertSame('/jobs', parse_url($uri, PHP_URL_PATH));
                parse_str(parse_url($uri, PHP_URL_QUERY), $params);
                $this->assertEquals([...$result['filters'], 'category_id' => $result['categories'][$index]['id'], 'lang' => 'lt'], $params);
                $this->assertNotNull($link->querySelector('svg.discovery-branch-icon'));
            }
        }
    }

    public function test_taxonomy_counts_partner_only_categories_and_uses_the_same_path_as_search(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Transport']);
        $branch = $catalog->write('subcategories', null, ['name' => 'Road transport', 'parent_id' => $category->registry_id]);
        $role = $catalog->write('professions', null, ['name' => 'Driver', 'parent_id' => $branch->id]);
        $path = ['category_id' => $category->id, 'subcategory_id' => $branch->id, 'profession_id' => $role->id];
        $this->offer($this->riga, 301, $path);
        $this->offer($this->lund, 302, ['category_id' => $category->id]);
        $this->offer($this->lund, 303, ['listed' => false] + $path);
        $this->offer($this->riga, 304);

        $this->getJson(self::API.'categories')->assertOk()
            ->assertJsonPath('data.children.0.id', $category->id)->assertJsonPath('data.children.0.jobs_count', 2);
        $root = $this->assertSearchMatches('categories/'.$category->id, 0, ['301', '302']);
        $this->assertSame(1, $root['children'][0]['jobs_count']);
        $this->assertSame(1, $root['popular_professions'][0]['jobs_count']);
        $this->assertCount(2, $root['cities']);
        $this->getJson(self::API.'cities/'.$this->riga->id)->assertOk()
            ->assertJsonPath('data.categories.0.id', $category->id)->assertJsonPath('data.categories.0.jobs_count', 1);
        $sub = $this->assertSearchMatches('subcategories/'.$branch->id, 0, ['301']);
        $this->assertSame(1, $sub['children'][0]['jobs_count']);
        $this->assertSearchMatches('professions/'.$role->id, 0, ['301']);
        $catalog->write('categories', $category->id, ['active' => false]);
        $this->getJson(self::API.'categories')->assertOk()->assertJsonCount(0, 'data.children');
        $this->getJson(self::API.'professions/'.$role->id)->assertNotFound();
    }

    public function test_ten_home_city_shortcuts_can_come_entirely_from_partner_listings(): void
    {
        $region = $this->lund->region;
        foreach (range(1, 11) as $index) {
            $city = $this->geographicCity($region, 'Town '.$index);
            $this->offer($city, 500 + $index);
        }
        $this->offer($city, 512);

        $data = $this->getJson('/api/v1/public/home')->assertOk()->assertJsonCount(10, 'data.cities')
            ->json('data.cities');
        $this->assertSame($city->id, $data[0]['city_id']);
        $this->assertSame(2, $data[0]['jobs_count']);
        $this->assertCount(10, array_unique(array_column($data, 'city_id')));
    }

    public function test_home_counts_active_sources_once_and_reflects_withdrawal_and_expiry(): void
    {
        $category = app(ReferenceCatalog::class)->write('categories', null, ['name' => 'Manufacturing']);
        $path = ['category_id' => $category->id];
        $lv = $this->offer($this->riga, 401, $path);
        $this->offer($this->lund, 402, $path);
        $this->offer($this->lund, 403, ['listed' => false] + $path);
        $local = JobListing::factory()->published()->create(['country' => 'LV', 'city' => $this->riga->name] + $path);
        $local->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LV', 'region_id' => $this->riga->region_id, 'city_id' => $this->riga->id,
        ]]]);
        UztVacancy::query()->create([
            'number' => 'DV-999090', 'title' => 'Vilnius role', 'employer' => 'Fixture',
            'municipality' => 'Vilniaus miesto sav.', 'summary' => 'Skelbimas', 'listed' => true,
            'published_on' => '2026-12-13', 'expires_on' => '2026-12-13',
        ]);
        $cities = $this->getJson('/api/v1/public/home')->assertOk()->assertJsonPath('data.total_jobs', 4)
            ->assertJsonCount(1, 'data.latest_jobs')->assertJsonPath('data.uzt.total', 1)
            ->assertJsonPath('data.partners.total', 2)->assertJsonCount(2, 'data.partners.data')
            ->assertJsonPath('data.categories.0.jobs_count', 3)
            ->assertJsonMissing(['title' => 'Discovery offer 403'])->json('data.cities');
        $this->assertCount(2, $cities);
        $this->assertSame(['LV' => 2, 'SE' => 1], array_column($cities, 'jobs_count', 'country'));
        $lv->forceFill(['listed' => false])->save();
        $this->getJson('/api/v1/public/home')->assertOk()->assertJsonPath('data.total_jobs', 3)
            ->assertJsonPath('data.categories.0.jobs_count', 2)
            ->assertJsonPath('data.partners.total', 1)->assertJsonPath('data.partners.data.0.country', 'SE');
        $this->travelTo(now()->parse('2026-12-13 23:01:00 UTC'));
        $this->getJson('/api/v1/public/home')->assertOk()->assertJsonPath('data.total_jobs', 1)
            ->assertJsonPath('data.categories.0.jobs_count', 1)
            ->assertJsonMissingPath('data.partners')->assertJsonMissingPath('data.uzt');
    }

    public function test_a_role_with_two_paths_and_a_branch_only_offer_each_count_once_for_their_root(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Transport']);
        $road = $catalog->write('subcategories', null, ['name' => 'Road', 'parent_id' => $category->registry_id]);
        $role = $catalog->write('professions', null, ['name' => 'Driver', 'parent_id' => $road->id]);
        $freight = $catalog->write('subcategories', null, ['name' => 'Freight', 'parent_id' => $category->registry_id]);
        ReferenceEntry::query()->findOrFail($role->id)->outgoingLinks()->save((new OccupationReferenceLink)->forceFill([
            'reference_id' => $freight->id, 'kind' => 'category', 'enabled' => true,
        ]));
        $this->offer($this->riga, 601, [
            'category_id' => $category->id, 'subcategory_id' => $road->id, 'profession_id' => $role->id,
        ]);
        $this->offer($this->lund, 602, ['category_id' => $category->id, 'subcategory_id' => $freight->id]);

        $totals = app(ExternalVacancyCounts::class)->occupations();
        $this->assertSame([$category->id => 2], $totals['categories']);
        $this->assertSame(1, $totals['subcategories'][$road->id]);
        $this->assertSame(2, $totals['subcategories'][$freight->id]);
        $this->assertSearchMatches('subcategories/'.$freight->id, 0, ['601', '602']);
    }

    public function test_first_html_includes_matching_titles_and_original_links_without_javascript(): void
    {
        $category = app(ReferenceCatalog::class)->write('categories', null, ['name' => 'Production']);
        $lv = $this->offer($this->riga, 501, ['category_id' => $category->id]);
        $se = $this->offer($this->lund, 502);
        $hidden = $this->offer($this->riga, 503, ['listed' => false, 'category_id' => $category->id]);

        foreach ([
            '/' => [$lv, $se],
            '/jobs' => [$lv, $se],
            '/jobs?country_code=LV' => [$lv],
            '/job-locations/countries/'.$lv->country_id => [$lv],
            '/job-locations/regions/'.$lv->region_id => [$lv],
            '/job-locations/cities/'.$se->city_id => [$se],
            '/job-categories/categories/'.$category->id => [$lv],
        ] as $path => $visible) {
            $body = $this->get($path)->assertOk()->getContent();
            $main = HTMLDocument::createFromString($body, LIBXML_NOERROR, 'UTF-8')->querySelector('main');
            $this->assertNotNull($main, $path);
            foreach ([$lv, $se, $hidden] as $offer) {
                $url = $offer->feed->url($offer->original_id);
                $shown = in_array($offer, $visible, true);
                $this->assertSame($shown, str_contains($main->textContent, $offer->title), $path.' '.$offer->title);
                $this->assertSame($shown, $main->querySelector('a[href="'.$url.'"]') !== null, $path.' '.$url);
                if ($shown) {
                    $this->assertNotNull($main->querySelector('a[href="'.$offer->feed->dataset().'"]'), $path);
                }
            }
        }
    }
}
