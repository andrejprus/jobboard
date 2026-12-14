<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\Country;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Queries\Jobs\PartnerSearch;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\PartnerOccupation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PartnerFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function path(string $rootCode, string $branchCode, string $code): array
    {
        $catalog = app(ReferenceCatalog::class);
        $root = $catalog->write('categories', null, ['name' => ucfirst($rootCode), 'code' => $rootCode]);
        $branch = $catalog->write('subcategories', null, [
            'name' => 'Branch '.$branchCode, 'code' => $branchCode, 'parent_id' => $root->registry_id,
        ]);
        $role = $catalog->write('professions', null, [
            'name' => 'Role '.$code, 'code' => $code, 'parent_id' => $branch->id,
            'labels' => ['en' => 'Test occupation '.$code, 'lv' => 'Tests '.$code],
        ]);

        return ['category_id' => $root->id, 'subcategory_id' => $branch->id, 'profession_id' => $role->id];
    }

    private function vacancy(PartnerFeed $feed, string $number, array $fields = []): PartnerVacancy
    {
        return PartnerVacancy::query()->forceCreate($fields + [
            'feed' => $feed, 'number' => $number, 'original_id' => $number, 'listed' => true,
            'title' => 'Position '.$number, 'employer' => 'Example', 'generation' => (string) Str::uuid(),
            'published_on' => $feed->today(), 'expires_on' => $feed->today(),
        ]);
    }

    public function test_local_occupation_names_resolve_to_the_shared_active_profession_across_sources(): void
    {
        $florist = $this->path('flowers', '7319', '731904');
        $matcher = new PartnerOccupation;
        self::assertSame($florist, $matcher->resolve(PartnerFeed::Nva, null, 'FLORISTS'));
        self::assertSame($florist, $matcher->resolve(PartnerFeed::JobStream, 'Florist', 'Butik i Stockholm'));
        self::assertNull($matcher->resolve(PartnerFeed::JobStream, 'Floristassistent', '')['profession_id']);
    }

    public function test_official_names_resolve_to_live_paths_once_per_import_and_never_by_substring(): void
    {
        $driver = $this->path('transport', '8332', '833201');
        $forklift = $this->path('supply', '8344', '834404');
        $nurse = $this->path('medical', '2221', '222101');
        $unknown = array_fill_keys(array_keys($nurse), null);
        $matcher = new PartnerOccupation;
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $this->assertSame($driver, $matcher->resolve(PartnerFeed::JobStream, 'Lastbilsförare', 'Different headline'));
        $initial = $queries;
        $this->assertSame($forklift, $matcher->resolve(PartnerFeed::JobStream, ' TRUCKFÖRARE ', 'Lastbilsförare'));
        $this->assertSame($nurse, $matcher->resolve(PartnerFeed::Nva, null, 'MĀSA/ vispārējās aprūpes MĀSA'));
        $this->assertSame($nurse, $matcher->resolve(PartnerFeed::JobStream, 'Sjuksköterska, grundutbildad', ''));
        $this->assertSame($driver, $matcher->resolve(PartnerFeed::Nva, 'Transports / Loģistika', 'KRAVAS AUTOMOBIĻA VADĪTĀJS'));
        $this->assertSame($driver, $matcher->resolve(PartnerFeed::Nva, null, 'Tests 833201'));
        $this->assertSame($unknown, $matcher->resolve(PartnerFeed::JobStream, null, 'Kontor för Lastbilsförare'));
        $this->assertSame($unknown, $matcher->resolve(PartnerFeed::Nva, 'Transports / Loģistika', 'Cita'));
        $this->assertSame($initial, $queries);
        ReferenceEntry::query()->whereKey($driver['profession_id'])->update(['active' => false]);
        $this->assertSame(array_replace($driver, ['profession_id' => null]), (new PartnerOccupation)->resolve(PartnerFeed::JobStream, 'Lastbilsförare', ''));
        ReferenceEntry::query()->whereKey($driver['subcategory_id'])->update(['active' => false]);
        $this->assertSame($unknown, (new PartnerOccupation)->resolve(PartnerFeed::JobStream, 'Lastbilsförare', ''));
    }

    public function test_public_and_candidate_searches_match_only_active_primary_and_linked_paths_in_a_mixed_selection(): void
    {
        $driver = $this->path('transport', '8332', '833201');
        $nurse = $this->path('medical', '2221', '222101');
        $other = $this->path('supply', '8344', '834404');
        $link = ReferenceEntry::query()->findOrFail($other['profession_id'])->outgoingLinks()
            ->save((new OccupationReferenceLink)->forceFill([
                'reference_id' => $driver['subcategory_id'], 'kind' => 'category', 'enabled' => true,
            ]));
        $sibling = app(ReferenceCatalog::class)->write('subcategories', null, [
            'name' => 'Sibling', 'parent_id' => ReferenceEntry::query()->findOrFail($driver['subcategory_id'])->parent_id,
        ]);
        $this->vacancy(PartnerFeed::JobStream, '1', $driver);
        $this->vacancy(PartnerFeed::Nva, '2', $nurse);
        $this->vacancy(PartnerFeed::JobStream, '3', $other);
        $this->vacancy(PartnerFeed::Nva, '4', ['profession_id' => null] + $driver);
        $this->vacancy(PartnerFeed::Nva, '5', ['category_id' => $nurse['category_id']]);
        $this->vacancy(PartnerFeed::Nva, '6', ['category_id' => $driver['category_id']]);
        $this->vacancy(PartnerFeed::Nva, '7', ['category_id' => $driver['category_id'], 'subcategory_id' => $sibling->id]);
        $this->vacancy(PartnerFeed::JobStream, '8', ['listed' => false] + $other);
        $filters = ['category_ids' => [$driver['category_id'], $nurse['category_id']], 'subcategory_ids' => [$driver['subcategory_id']]];
        Sanctum::actingAs($this->seeker());
        foreach (['/api/v1/public/jobs', '/api/v1/candidate/jobs'] as $url) {
            $rows = $this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonPath('partners.total', 5)->json('partners.data');
            $this->assertEqualsCanonicalizing(['1', '2', '3', '4', '5'], array_column($rows, 'number'));
            $this->getJson($url.'?'.http_build_query($filters + ['profession_ids' => [$driver['profession_id']]]))
                ->assertOk()->assertJsonPath('partners.total', 1)->assertJsonPath('partners.data.0.number', '1');
        }
        $search = app(PartnerSearch::class);
        $this->assertSame(['1'], $search->query(['q' => '833201'])->pluck('number')->all());
        $this->assertSame(['1'], $search->query(['q' => '"Test occupation 833201"'])->pluck('number')->all());
        $link->forceFill(['enabled' => false])->save();
        $this->assertSame(4, $search->query($filters)->count());
        ReferenceEntry::query()->whereKey($driver['subcategory_id'])->update(['active' => false]);
        $this->assertSame(2, $search->query($filters)->count());
        $this->assertNull($search->page(['profession_id' => $driver['profession_id']], 1));
        $this->assertNull($search->page(['q' => '833201'], 1));
    }

    public function test_ce_shortcut_uses_the_driver_group_and_explicit_headlines_without_matching_office_or_service(): void
    {
        $driver = $this->path('transport', '8332', '833201');
        $this->vacancy(PartnerFeed::Nva, '1', $driver);
        $this->vacancy(PartnerFeed::JobStream, '2', ['title' => 'CE-chaufför']);
        $this->vacancy(PartnerFeed::JobStream, '3', ['title' => 'Office service']);
        $this->vacancy(PartnerFeed::Nva, '4', ['title' => 'Vadītājs (CE)']);
        $search = app(PartnerSearch::class);
        $this->assertEqualsCanonicalizing(['1', '2', '4'], $search->query(['q' => 'CE'])->pluck('number')->all());
        $this->assertSame(['3'], $search->query(['q' => 'office NOT driver'])->pluck('number')->all());
    }

    public function test_general_search_respects_each_source_day_salary_and_missing_attributes(): void
    {
        $this->travelTo(now()->parse('2026-12-13T22:30:00Z'));
        $this->vacancy(PartnerFeed::Nva, '10', ['title' => 'Finanšu eksperts', 'pay_min' => '1250', 'pay_max' => '1700']);
        $this->vacancy(PartnerFeed::Nva, '11', ['pay_min' => '1850', 'published_on' => '2026-12-03']);
        $this->vacancy(PartnerFeed::Nva, '12', ['expires_on' => '2026-12-13']);
        $this->vacancy(PartnerFeed::JobStream, '13', ['published_on' => '2026-12-14']);
        $this->vacancy(PartnerFeed::JobStream, '14', ['title' => 'Elektriker', 'category' => 'Installation']);
        $this->vacancy(PartnerFeed::Nva, '15', ['listed' => false]);
        $search = app(PartnerSearch::class);
        $this->assertSame(3, $search->query([])->count());
        $this->assertSame(3, $search->page([], 1, 2)->total());
        $this->assertSame(['11'], $search->page([], 2, 2)->pluck('number')->all());
        $this->assertSame(2, $search->query(['only_new' => true])->count());
        $this->assertSame(['14'], $search->query(['search' => 'Installation AND Elektriker'])->pluck('number')->all());
        $this->assertSame(['10'], $search->query(['q' => 'FINANŠU'])->pluck('number')->all());
        $this->assertSame(['10'], $search->query(['salary_min' => 1500, 'salary_max' => 1600])->pluck('number')->all());
        $this->assertSame(['11', '10'], $search->page(['sort' => 'salary_desc', 'salary_currency' => 'EUR'], 1)->pluck('number')->all());
        $this->assertSame(2, $search->query(['has_salary' => true])->count());
        $this->assertSame(1, $search->query(['country_code' => 'SE'])->count());
        foreach ([['work_mode' => 'remote'], ['skills' => [1]]] as $filters) {
            $this->assertSame(0, $search->query($filters)->count());
            $this->assertNull($search->page($filters, 1));
        }
        foreach ([['country_code' => 'LT'], ['salary_period' => 'month'], ['salary_currency' => 'SEK'],
            ['country_code' => 'SE', 'has_salary' => true], ['verified_company' => true]] as $filters) {
            $this->assertNull($search->query($filters));
        }
    }

    public function test_hierarchy_and_radius_use_only_known_active_cities_in_the_same_country(): void
    {
        foreach (PartnerFeed::cases() as $feed) {
            Country::query()->where('code', $feed->value)->first() ?? Country::factory()->create(['code' => $feed->value, 'is_active' => true]);
        }
        $one = $this->geographicRegion('LV', 'LV-A', 'North');
        $two = $this->geographicRegion('LV', 'LV-B', 'South');
        $three = $this->geographicRegion('SE', 'SE-A', 'West');
        foreach ([[$one, 'Rīga', 56.95], [$two, 'Nearby', 56.96], [$one, 'Far', 58.00], [$three, 'Other', 56.95]] as $i => [$region, $name, $lat]) {
            $city = $this->geographicCity($region, $name);
            $city->forceFill(['latitude' => $lat, 'longitude' => 24.11])->save();
            $cities[] = $city;
            $this->vacancy($i === 3 ? PartnerFeed::JobStream : PartnerFeed::Nva, (string) $i, [
                'country_id' => $region->country_id, 'region_id' => $region->id, 'city_id' => $city->id, 'location' => $name,
            ]);
        }
        $this->vacancy(PartnerFeed::Nva, '5', ['location' => 'Rīga']);
        $search = app(PartnerSearch::class);
        $this->assertSame(3, $search->query(['country_id' => $one->country_id])->count());
        $this->assertSame(2, $search->query(['region_id' => $one->id])->count());
        $this->assertSame(2, $search->query(['location' => 'RĪGA'])->count());
        $this->assertSame(1, $search->query(['city' => 'Rīga'])->count());
        $city = ['country_code' => 'LV', 'region_id' => $one->id, 'city_id' => $cities[0]->id];
        $this->assertSame(['0'], $search->query($city)->pluck('number')->all());
        $this->assertEqualsCanonicalizing(['0', '1'], $search->query($city + ['radius_km' => 10])->pluck('number')->all());
        $cities[1]->forceFill(['is_active' => false])->save();
        $this->assertSame(1, $search->query($city + ['radius_km' => 10])->count());
        $this->assertSame(0, $search->query(['radius_km' => 10])->count());
    }
}
