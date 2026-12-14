<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\PartnerVacancy;
use App\Models\Jobs\UztVacancy;
use App\Queries\Jobs\ExternalVacancyCounts;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class HomeExternalCountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_counts_check_availability_once_and_drop_empty_candidates(): void
    {
        $this->travelTo(now()->parse('2026-12-13 12:00:00 UTC'));
        if (! Country::query()->where('code', 'LV')->exists()) {
            Country::factory()->create(['code' => 'LV', 'is_active' => true]);
        }
        $region = $this->geographicRegion('LV', 'LV-RIX', 'Rīga');
        $city = $this->geographicCity($region, 'Rīga');
        $other = $this->geographicCity($region, 'Other');
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Transport']);
        $branch = $catalog->write('subcategories', null, ['name' => 'Road', 'parent_id' => $category->registry_id]);
        $role = $catalog->write('professions', null, ['name' => 'Driver', 'parent_id' => $branch->id]);
        $path = ['subcategory_id' => $branch->id, 'profession_id' => $role->id];
        foreach ([
            $path + ['pay_min' => 1300],
            ['subcategory_id' => $branch->id],
            [],
            $path + ['listed' => false],
            $path + ['city_id' => $other->id, 'published_on' => '2026-12-12', 'expires_on' => '2026-12-12'],
            $path + ['city_id' => $other->id, 'published_on' => '2026-12-14', 'expires_on' => '2026-12-15'],
        ] as $number => $fields) {
            PartnerVacancy::query()->forceCreate($fields + [
                'feed' => PartnerFeed::Nva, 'number' => (string) $number, 'original_id' => (string) $number,
                'generation' => (string) Str::uuid(), 'title' => 'Offer '.$number, 'listed' => true,
                'country_id' => $city->country_id, 'region_id' => $region->id, 'city_id' => $city->id,
                'category_id' => $category->id, 'published_on' => '2026-12-13', 'expires_on' => '2026-12-13',
            ]);
        }
        UztVacancy::query()->create([
            'number' => 'DV-111100', 'profession_id' => $role->id, 'title' => 'Driver', 'employer' => 'Fixture',
            'municipality' => 'Vilniaus miesto sav.', 'summary' => 'Skelbimas', 'listed' => true,
            'published_on' => '2026-12-13', 'expires_on' => '2026-12-13',
        ]);

        $feedChecks = [];
        DB::listen(static function (QueryExecuted $event) use (&$feedChecks): void {
            if (str_contains($event->sql, 'vacancies_count') && in_array(PartnerFeed::Nva->value, $event->bindings, true)) {
                $feedChecks[] = count(array_keys($event->bindings, PartnerFeed::Nva->value, true));
            }
        });
        $counts = app(ExternalVacancyCounts::class);
        $cities = $counts->places(JobDiscoveryKind::Cities);
        $this->assertSame(3, $cities[$city->id]);
        $this->assertArrayNotHasKey($other->id, $cities);
        $this->assertSame([
            'categories' => [$category->id => 4],
            'subcategories' => [$branch->id => 3],
            'professions' => [$role->id => 2],
        ], $counts->occupations());
        $this->assertSame([1, 1, 1, 1], $feedChecks);

        $filters = ['country_code' => 'LV', 'salary_min' => 1200];
        $this->assertSame([$city->id => 1], $counts->places(JobDiscoveryKind::Cities, $filters));
        $this->assertSame([
            'categories' => [$category->id => 1],
            'subcategories' => [$branch->id => 1],
            'professions' => [$role->id => 1],
        ], $counts->occupations($filters));
        $city->update(['is_active' => false]);
        $this->assertArrayNotHasKey($city->id, $counts->places(JobDiscoveryKind::Cities));
        $this->travelTo(now()->parse('2026-12-13 22:15:00 UTC'));
        $this->assertSame([$other->id => 1], $counts->places(JobDiscoveryKind::Cities));
        $this->assertSame([$role->id => 1], $counts->occupations()['professions']);
    }

    public function test_top_preserves_local_leaders_in_ties_and_includes_external_winners(): void
    {
        $ids = Category::factory()->count(4)->create()->modelKeys();
        foreach ([1, 2, 3] as $index => $jobs) {
            JobListing::factory()->count($jobs)->published()->create(['category_id' => $ids[$index]]);
        }
        $query = Category::query()->whereKey($ids)->withCount('jobs');
        $external = [$ids[0] => 2, $ids[1] => 1, $ids[3] => 3];
        $this->assertSame([$ids[2], $ids[1], $ids[0]], ExternalVacancyCounts::top(clone $query, $external, 3)->modelKeys());
        $external[$ids[3]] = 5;
        $this->assertSame([$ids[3] => 5, $ids[2] => 3, $ids[1] => 3],
            ExternalVacancyCounts::top(clone $query, $external, 3)->pluck('jobs_count', 'id')->all());
        $this->assertSame([$ids[2] => 3, $ids[1] => 2], ExternalVacancyCounts::top($query, [], 2)->pluck('jobs_count', 'id')->all());
    }
}
