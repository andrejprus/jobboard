<?php

namespace Tests\Feature\Jobs;

use App\Actions\Jobs\ImportPartnerVacancies;
use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Jobs\PartnerLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PartnerLocationsTest extends TestCase
{
    use RefreshDatabase;

    private function country(PartnerFeed $feed): Country
    {
        return Country::query()->where('code', $feed->value)->first()
            ?? Country::factory()->create(['code' => $feed->value, 'is_active' => true]);
    }

    private function vacancy(PartnerFeed $feed, string $number, ?string $location = null): PartnerVacancy
    {
        return PartnerVacancy::query()->forceCreate([
            'feed' => $feed, 'number' => $number, 'original_id' => $number, 'listed' => true,
            'title' => 'Fixture '.$number, 'employer' => 'Example', 'location' => $location, 'generation' => (string) Str::uuid(),
            'published_on' => '2026-12-13', 'expires_on' => '2026-12-13',
        ]);
    }

    public function test_old_vacancies_survive_migration_and_rollback_with_nullable_references(): void
    {
        $migration = require database_path('migrations/2026_12_30_000001_link_partner_vacancies.php');
        $migration->down();
        $row = $this->vacancy(PartnerFeed::Nva, '144');
        $migration->up();
        $this->assertSame('Fixture 144', $row->refresh()->title);
        $keys = collect(Schema::getForeignKeys($row->getTable()))->keyBy('columns.0');
        foreach (['country_id' => Country::class, 'region_id' => Region::class, 'city_id' => City::class,
            'category_id' => Category::class, 'subcategory_id' => ReferenceEntry::class, 'profession_id' => ReferenceEntry::class] as $key => $model) {
            $this->assertNull($row->$key);
            $this->assertSame((new $model)->getTable(), $keys[$key]['foreign_table']);
            $this->assertSame('set null', $keys[$key]['on_delete']);
            $this->assertTrue(Schema::hasIndex($row->getTable(), [$key, 'listed', 'expires_on']));
        }
        $migration->down();
        $this->assertSame('Fixture 144', $row->refresh()->title);
        $this->assertFalse(Schema::hasColumn($row->getTable(), 'country_id'));
        $migration->up();
    }

    public function test_each_source_uses_its_own_calendar_when_the_search_has_no_country(): void
    {
        $this->travelTo(now()->parse('2026-12-13 22:30:00 UTC'));
        $this->vacancy(PartnerFeed::Nva, '1');
        $swedish = $this->vacancy(PartnerFeed::JobStream, '2');
        $this->assertSame([$swedish->id], PartnerVacancy::query()->available()->pluck('id')->all());
        $this->assertFalse(PartnerVacancy::query()->available(PartnerFeed::Nva)->exists());
        $before = Cache::get(PartnerVacancy::REVISION);
        $swedish->forceFill(['listed' => false])->save();
        $this->assertNotSame($before, Cache::get(PartnerVacancy::REVISION));
        $this->assertFalse(PartnerVacancy::query()->available()->exists());
        $this->travelTo(now()->parse('2026-12-12 22:30:00 UTC'));
        $this->assertSame(['1'], PartnerVacancy::query()->available()->pluck('number')->all());
    }

    public function test_latvian_addresses_distinguish_municipalities_parishes_and_city_namesakes(): void
    {
        $country = $this->country(PartnerFeed::Nva);
        $region = Region::factory()->for($country)->create(['name' => 'Ropažu novads']);
        $other = Region::factory()->for($country)->create(['name' => 'Ogres novads']);
        $jelgava = Region::factory()->for($country)->create(['name' => 'Jelgava']);
        Region::factory()->for($country)->create(['name' => 'Jelgavas novads', 'alternate_names' => ['Jelgava']]);
        $city = City::factory()->for($region)->create(['name' => 'Ulbroka', 'alternate_names' => ['Test alias']]);
        City::factory()->for($other)->create(['name' => 'Ulbroka']);
        City::factory()->for($other)->create(['name' => 'Inactive', 'is_active' => false]);
        $resolve = app(PartnerLocation::class);
        $links = ['country_id' => $country->id, 'region_id' => $region->id, 'city_id' => $city->id];
        $this->assertSame($links, $resolve->resolve(PartnerFeed::Nva, 'Iela 2, Ulbroka, Stopiņu pag., Ropažu nov.'));
        $this->assertSame($links, $resolve->resolve(PartnerFeed::Nva, 'Test alias, Ropazu nov'));
        $this->assertSame($jelgava->id, $resolve->resolve(PartnerFeed::Nva, 'Jelgava')['region_id']);
        $this->assertNull($resolve->resolve(PartnerFeed::Nva, 'Test alias, Unknown nov.')['city_id']);
        $this->assertNull($resolve->resolve(PartnerFeed::Nva, 'Ulbroka')['city_id']);
        $this->assertNull($resolve->resolve(PartnerFeed::Nva, 'Inactive')['city_id']);
        $this->assertSame([...$links, 'city_id' => null], $resolve->resolve(PartnerFeed::Nva, 'Stopiņu pag., Ropažu nov.'));
    }

    public function test_only_committed_changes_invalidate_the_partner_revision(): void
    {
        $row = $this->vacancy(PartnerFeed::Nva, '200');
        $before = Cache::get(PartnerVacancy::REVISION);
        $this->assertNotNull($before);
        $row->save();
        $this->assertSame($before, Cache::get(PartnerVacancy::REVISION));
        DB::beginTransaction();
        try {
            $row->forceFill(['listed' => false])->save();
            $this->assertSame($before, Cache::get(PartnerVacancy::REVISION));
        } finally {
            DB::rollBack();
        }
        $this->assertSame($before, Cache::get(PartnerVacancy::REVISION));
        $this->assertTrue((bool) $row->refresh()->listed);
        $row->delete();
        $this->assertNotSame($before, Cache::get(PartnerVacancy::REVISION));
    }

    public function test_swedish_municipalities_use_official_counties_and_never_resolve_an_ambiguous_city(): void
    {
        $country = $this->country(PartnerFeed::JobStream);
        $skane = Region::factory()->for($country)->create(['name' => 'Skåne län']);
        $uppsala = Region::factory()->for($country)->create(['name' => 'Uppsala län']);
        $vastra = Region::factory()->for($country)->create(['name' => 'Västra Götalands län']);
        $lund = City::factory()->for($skane)->create(['name' => 'Lund']);
        City::factory()->for($uppsala)->create(['name' => 'Lund']);
        City::factory()->for($uppsala)->create(['name' => 'Stockholm']);
        City::factory()->for($vastra)->create(['name' => 'Skåra']);
        $skara = City::factory()->for($vastra)->create(['name' => 'Skara']);
        City::factory()->for($uppsala)->count(2)->create(['name' => 'Knivsta']);
        $resolve = app(PartnerLocation::class);
        $this->assertSame($lund->id, $resolve->resolve(PartnerFeed::JobStream, 'Lund')['city_id']);
        $this->assertSame($skara->id, $resolve->resolve(PartnerFeed::JobStream, 'Skara')['city_id']);
        $this->assertNull($resolve->resolve(PartnerFeed::JobStream, 'Stockholm')['city_id']);
        $this->assertSame($uppsala->id, $resolve->resolve(PartnerFeed::JobStream, 'Håbo')['region_id']);
        $this->assertSame(['country_id' => $country->id, 'region_id' => $uppsala->id, 'city_id' => null],
            $resolve->resolve(PartnerFeed::JobStream, 'Knivsta'));
        $this->assertSame(['country_id' => $country->id, 'region_id' => $skane->id, 'city_id' => null],
            $resolve->resolve(PartnerFeed::JobStream, 'Skåne län'));
        $this->assertSame(['country_id' => $country->id, 'region_id' => null, 'city_id' => null],
            $resolve->resolve(PartnerFeed::JobStream, null));
    }

    public function test_relink_runs_in_batches_and_preserves_every_original_field_on_retries(): void
    {
        $country = $this->country(PartnerFeed::Nva);
        $region = Region::factory()->for($country)->create(['name' => 'Rīga']);
        $city = City::factory()->for($region)->create(['name' => 'Rīga']);
        $row = $this->vacancy(PartnerFeed::Nva, '1', 'Rīga');
        $rows = [];
        for ($i = 2; $i <= 501; $i++) {
            $rows[] = [...$row->getAttributes(), 'id' => $row->id + $i, 'number' => (string) $i];
        }
        PartnerVacancy::query()->insert($rows);
        $source = Arr::except($row->refresh()->getAttributes(), [
            'country_id', 'region_id', 'city_id', 'category_id', 'subcategory_id', 'profession_id',
        ]);
        $revision = Cache::get(PartnerVacancy::REVISION);
        $this->travel(1)->hours();
        $this->artisan('jobboard:vacancies:link --feed=LV --dry-run')->assertSuccessful();
        $this->assertSame($revision, Cache::get(PartnerVacancy::REVISION));
        $this->assertNull($row->refresh()->country_id);
        $this->artisan('jobboard:vacancies:link --feed=LV')->assertSuccessful();
        $this->assertNotSame($revision, Cache::get(PartnerVacancy::REVISION));
        $revision = Cache::get(PartnerVacancy::REVISION);
        $this->assertSame(501, PartnerVacancy::query()->whereBelongsTo($city)->count());
        $this->assertSame($source, Arr::only($row->refresh()->getAttributes(), array_keys($source)));
        $this->assertTrue($row->country->is($country));
        $this->assertTrue($row->region->is($region));
        $this->assertTrue($row->city->is($city));
        $this->artisan('jobboard:vacancies:link')->assertSuccessful();
        $this->assertSame($revision, Cache::get(PartnerVacancy::REVISION));
        $this->artisan('jobboard:vacancies:link --feed=invalid')->expectsOutput(__('console.partner_link.invalid'))->assertExitCode(2);
    }

    public function test_fresh_import_links_to_the_same_directory_and_invalidates_the_revision(): void
    {
        $this->travelTo(now()->parse('2026-12-13 12:00:00 UTC'));
        $country = $this->country(PartnerFeed::JobStream);
        $region = Region::factory()->for($country)->create(['name' => 'Västra Götalands län']);
        $city = City::factory()->for($region)->create(['name' => 'Gothenburg', 'alternate_names' => ['Göteborg']]);
        $locality = City::factory()->for($region)->create(['name' => 'Torslanda']);
        $catalog = app(ReferenceCatalog::class);
        $parent = $catalog->write('categories', null, ['name' => 'Exploration']);
        $branch = $catalog->write('subcategories', null, ['name' => 'Research', 'parent_id' => $parent->registry_id]);
        $role = $catalog->write('professions', null, [
            'name' => 'Research technician', 'parent_id' => $branch->id, 'labels' => ['sv' => 'Provtekniker för forskning'],
        ]);
        $ad = ['id' => '1345', 'removed' => false, 'headline' => 'Fixture', 'publication_date' => '2026-12-13',
            'occupation' => ['label' => 'Provtekniker för forskning'],
            'application_deadline' => '2026-12-15', 'workplace_address' => ['municipality' => 'Göteborg']];
        $second = [...$ad, 'id' => '1346', 'workplace_address' => ['city' => 'Torslanda', 'municipality' => 'Göteborg']];
        $body = json_encode($ad, JSON_THROW_ON_ERROR)."\n".json_encode($second, JSON_THROW_ON_ERROR);
        Http::fake(['jobsearch.api.jobtechdev.se/*' => Http::response(['total' => ['value' => 0], 'hits' => []]),
            'jobstream.api.jobtechdev.se/*' => Http::response($body, 200, ['Content-Type' => 'application/jsonl'])]);
        $before = Cache::get(PartnerVacancy::REVISION);
        app(ImportPartnerVacancies::class)->handle(PartnerFeed::JobStream);
        $vacancy = PartnerVacancy::query()->whereBelongsTo($city)->whereBelongsTo($region)->whereBelongsTo($country)->sole();
        $this->assertSame($parent->id, $vacancy->jobCategory->id);
        $this->assertSame($branch->id, $vacancy->subcategory->id);
        $this->assertSame($role->id, $vacancy->profession->id);
        $this->assertSame('Torslanda, Göteborg', PartnerVacancy::query()->whereBelongsTo($locality)->sole()->location);
        $this->assertNotSame($before, Cache::get(PartnerVacancy::REVISION));
        $this->artisan('jobboard:vacancies:link --feed=SE')->assertSuccessful();
        $this->assertSame($role->id, $vacancy->refresh()->profession_id);
    }

    public function test_relink_respects_the_import_lock_and_does_not_change_the_vacancy_or_revision_when_busy(): void
    {
        $this->country(PartnerFeed::Nva);
        $row = $this->vacancy(PartnerFeed::Nva, '91', 'Rīga');
        $before = Cache::get(PartnerVacancy::REVISION);
        $lock = Cache::lock('partner:import:LV', 30);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('jobboard:vacancies:link --feed=LV')->expectsOutput(__('console.partner_link.busy'))->assertFailed();
            $this->assertNull($row->refresh()->country_id);
            $this->assertSame($before, Cache::get(PartnerVacancy::REVISION));
        } finally {
            $lock->release();
        }
    }
}
