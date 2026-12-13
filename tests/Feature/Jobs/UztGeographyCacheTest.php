<?php

namespace Tests\Feature\Jobs;

use App\Actions\Jobs\ImportUztVacancies;
use App\Models\Geography\City;
use App\Models\Jobs\UztVacancy;
use App\Queries\Jobs\UztGeography;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class UztGeographyCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Exercise real commits and rollbacks in a separate, disposable in-memory database.
        self::assertSame(':memory:', config('database.connections.'.config('database.default').'.database'));
        $this->artisan('migrate')->assertSuccessful();
    }

    private function fixtureCity(): City
    {
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');

        return $this->geographicCity($region, 'Vilnius');
    }

    public function test_totals_skip_the_second_vacancy_scan_and_follow_direct_writes_geography_and_vilnius_midnight(): void
    {
        $this->travelTo(now()->parse('2026-12-13 23:59:59 Europe/Vilnius'));
        $city = $this->fixtureCity();
        $region = $city->region()->firstOrFail();
        $tree = app(UztGeography::class);
        $empty = ['countries' => [], 'regions' => [], 'cities' => []];
        self::assertSame($empty, $tree->counts());
        $item = UztVacancy::query()->create([
            'number' => 'DV-01-1', 'title' => 'Sandėlininkas', 'employer' => 'Bandomoji įmonė',
            'municipality' => 'Vilniaus m. sav.', 'summary' => 'Sandėlis', 'listed' => true,
            'published_on' => '2026-12-12', 'expires_on' => '2026-12-13',
        ]);
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $cold = $tree->counts();
        self::assertSame([$city->id => 1], $cold['cities']);
        $coldQueries = $queries;
        $queries = 0;
        app()->setLocale('lt');
        self::assertSame($cold, app(UztGeography::class)->counts());
        self::assertLessThan($coldQueries, $queries);
        self::assertLessThanOrEqual(3, $queries);

        City::query()->whereKey($city->id)->update(['is_active' => false]);
        self::assertSame([], $tree->counts()['cities']);
        $region->update(['is_active' => false]);
        self::assertSame([], $tree->counts()['regions']);
        $item->update(['listed' => false]);
        self::assertSame($empty, $tree->counts());

        try {
            DB::transaction(function () use ($item, $tree): void {
                $item->update(['listed' => true]);
                self::assertSame(1, array_sum($tree->counts()['countries']));
                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('rollback', $exception->getMessage());
        }
        self::assertSame($empty, $tree->counts());
        $item->refresh()->update(['listed' => true]);
        self::assertSame(1, array_sum($tree->counts()['countries']));
        $this->travel(2)->seconds();
        self::assertSame($empty, $tree->counts());
        $item->update(['expires_on' => '2026-12-14']);
        self::assertSame(1, array_sum($tree->counts()['countries']));
        $item->delete();
        self::assertSame($empty, $tree->counts());
    }

    public function test_feed_replacement_invalidates_warm_totals_after_commit_even_with_the_same_number_of_jobs(): void
    {
        $this->travelTo(now()->parse('2026-12-13 12:00:00 Europe/Vilnius'));
        $city = $this->fixtureCity();
        $region = $city->region()->firstOrFail();
        $row = [
            '_id' => '00000000-0000-4000-8000-000000000001', 'darbo_vietos_id' => 'DV-01-4444',
            'profesijos_pareigybes_pav' => 'Sandėlininkas', 'darbdavys' => 'Bandomoji įmonė',
            'galioja_iki' => '2026-12-14', 'galioja_nuo' => '2026-12-01', 'ikelimo_data' => '2026-12-01',
            'profesijos_kodas' => '432104', 'darbo_aprasymas_lt' => 'Prekių apskaita.',
            'prelim_darbo_uzmokestis' => null, 'vid_darbo_uzmokestis' => null, 'maks_darbo_uzmokestis' => 2400,
            'valiuta' => 'EUR', 'ar_aktuali_siandien' => '1', 'statusas' => 'sukurta', 'ar_uzpildyta' => '0',
        ];
        $count = ['_data' => [['count()' => 1]]];
        $sequence = Http::fakeSequence();
        foreach (['Vilniaus miesto sav.', 'Vilniaus rajono sav.', 'Vilniaus rajono sav.'] as $name) {
            $sequence->push($count)->push(['_data' => [$row + ['darbo_vietos_sav_pav' => $name]]])->push($count);
        }
        $import = app(ImportUztVacancies::class);
        $tree = app(UztGeography::class);
        $import->handle();
        self::assertSame([$city->id => 1], $tree->counts()['cities']);
        $import->handle(dryRun: true);
        self::assertSame([$city->id => 1], $tree->counts()['cities']);
        $import->handle();
        self::assertSame([], $tree->counts()['cities']);
        self::assertSame([$region->id => 1], $tree->counts()['regions']);
    }
}
