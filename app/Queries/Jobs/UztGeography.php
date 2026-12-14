<?php

namespace App\Queries\Jobs;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class UztGeography
{
    private const TOTALS = 'uzt:municipalities:totals:v1';

    /**
     * UŽT publishes a municipality, not an address. Match its Lithuanian genitive to the
     * county code and city in the address register. A separate district never belongs
     * to the like-named city municipality. No inference for other towns or villages.
     *
     * @see https://osp.stat.gov.lt/regionine-statistika-pagal-statistikos-sritis
     * @see https://data.gov.lt/datasets/2894/
     */
    private const MUNICIPALITIES = [
        'LT-AL' => [
            'Alytaus miesto' => 'Alytus', 'Alytaus rajono' => null, 'Druskininkų' => 'Druskininkai',
            'Lazdijų rajono' => 'Lazdijai', 'Varėnos rajono' => 'Varėna',
        ],
        'LT-KL' => [
            'Klaipėdos miesto' => 'Klaipėda', 'Klaipėdos rajono' => null, 'Kretingos rajono' => 'Kretinga',
            'Neringos' => 'Neringa', 'Palangos miesto' => 'Palanga', 'Skuodo rajono' => 'Skuodas', 'Šilutės rajono' => 'Šilutė',
        ],
        'LT-KU' => [
            'Birštono' => 'Birštonas', 'Jonavos rajono' => 'Jonava', 'Kaišiadorių rajono' => 'Kaišiadorys',
            'Kauno miesto' => 'Kaunas', 'Kauno rajono' => null, 'Kėdainių rajono' => 'Kėdainiai',
            'Prienų rajono' => 'Prienai', 'Raseinių rajono' => 'Raseiniai',
        ],
        'LT-MR' => [
            'Kalvarijos' => 'Kalvarija', 'Kazlų Rūdos' => 'Kazlų Rūda', 'Marijampolės' => 'Marijampolė',
            'Šakių rajono' => 'Šakiai', 'Vilkaviškio rajono' => 'Vilkaviškis',
        ],
        'LT-PN' => [
            'Biržų rajono' => 'Biržai', 'Kupiškio rajono' => 'Kupiškis',
            'Panevėžio miesto' => 'Panevėžys', 'Panevėžio rajono' => null,
            'Pasvalio rajono' => 'Pasvalys', 'Rokiškio rajono' => 'Rokiškis',
        ],
        'LT-SA' => [
            'Akmenės rajono' => 'Naujoji Akmenė', 'Joniškio rajono' => 'Joniškis', 'Kelmės rajono' => 'Kelmė',
            'Pakruojo rajono' => 'Pakruojis', 'Radviliškio rajono' => 'Radviliškis',
            'Šiaulių miesto' => 'Šiauliai', 'Šiaulių rajono' => null,
        ],
        'LT-TA' => [
            'Jurbarko rajono' => 'Jurbarkas', 'Pagėgių' => 'Pagėgiai',
            'Šilalės rajono' => 'Šilalė', 'Tauragės rajono' => 'Tauragė',
        ],
        'LT-TE' => [
            'Mažeikių rajono' => 'Mažeikiai', 'Plungės rajono' => 'Plungė',
            'Rietavo' => 'Rietavas', 'Telšių rajono' => 'Telšiai',
        ],
        'LT-UT' => [
            'Anykščių rajono' => 'Anykščiai', 'Ignalinos rajono' => 'Ignalina', 'Molėtų rajono' => 'Molėtai',
            'Utenos rajono' => 'Utena', 'Visagino' => 'Visaginas', 'Zarasų rajono' => 'Zarasai',
        ],
        'LT-VL' => [
            'Elektrėnų' => 'Elektrėnai', 'Šalčininkų rajono' => 'Šalčininkai', 'Širvintų rajono' => 'Širvintos',
            'Švenčionių rajono' => 'Švenčionys', 'Trakų rajono' => 'Trakai', 'Ukmergės rajono' => 'Ukmergė',
            'Vilniaus miesto' => 'Vilnius', 'Vilniaus rajono' => null,
        ],
    ];

    /** @param Builder<UztVacancy> $query */
    public function constrain(Builder $query, ?int $regionId, ?int $cityId): void
    {
        $country = $this->lithuania();
        if (! $country) {
            $query->whereKey([]);

            return;
        }
        if ($regionId === null && $cityId === null) {
            return;
        }
        $names = [];
        foreach ($this->locations($country, $regionId, $cityId !== null) as $name => [, $city]) {
            if ($cityId === null || $cityId === $city) {
                $names[] = $name;
            }
        }
        $query->whereIn('municipality', $names);
    }

    /** @param Builder<UztVacancy> $query
     * @param list<int|string> $cityIds */
    public function withinCities(Builder $query, array $cityIds, ?int $regionId = null): void
    {
        $country = $this->lithuania();
        $selected = array_fill_keys($cityIds, true);
        $names = [];
        if ($country && $selected) {
            foreach ($this->locations($country, $regionId) as $name => [, $city]) {
                if ($city !== null && isset($selected[$city])) {
                    $names[] = $name;
                }
            }
        }
        $query->whereIn('municipality', $names);
    }

    /**
     * Only the external totals are shared. Always resolve active geography live,
     * including direct edits that did not publish a geography revision.
     *
     * @phpstan-impure
     *
     * @param  Builder<UztVacancy>|null  $matches
     * @return array{countries: array<int,int>, regions: array<int,int>, cities: array<int,int>}
     */
    public function counts(?Builder $matches = null): array
    {
        $counts = ['countries' => [], 'regions' => [], 'cities' => []];
        $totals = $matches ? $this->scan($matches) : $this->totals();
        if (! $totals['total']) {
            return $counts;
        }
        $country = $this->lithuania();
        if (! $country) {
            return $counts;
        }
        $counts['countries'][$country->id] = $totals['total'];
        if (! $totals['places']) {
            return $counts;
        }
        $locations = $this->locations($country);
        foreach ($totals['places'] as $name => $count) {
            [$region, $city] = $locations[$name] ?? [null, null];
            if ($region !== null) {
                $counts['regions'][$region] = ($counts['regions'][$region] ?? 0) + $count;
            }
            if ($city !== null) {
                $counts['cities'][$city] = ($counts['cities'][$city] ?? 0) + $count;
            }
        }

        return $counts;
    }

    /** @return array{total:int,places:array<string,int>} */
    private function totals(): array
    {
        // Never publish uncommitted changes or hide changes within the transaction.
        if (DB::transactionLevel() > 0) {
            return $this->scan();
        }

        $day = now(UztVacancy::ZONE)->toDateString();
        $cache = Cache::many([UztVacancy::GEOGRAPHY_REVISION, self::TOTALS]);
        $revision = $cache[UztVacancy::GEOGRAPHY_REVISION]
            ?? Cache::rememberForever(UztVacancy::GEOGRAPHY_REVISION, static fn () => (string) Str::uuid());
        $saved = $cache[self::TOTALS];
        if ($saved && $saved['revision'] === $revision && $saved['day'] === $day) {
            return $saved['counts'];
        }

        // Keep one bounded slot even on file stores. A concurrent import changes
        // the revision, making a late write from the previous generation harmless.
        $counts = $this->scan();
        Cache::put(self::TOTALS, compact('revision', 'day', 'counts'), now()->addMinutes(10));

        return $counts;
    }

    /** @param Builder<UztVacancy>|null $matches
     * @return array{total:int,places:array<string,int>} */
    private function scan(?Builder $matches = null): array
    {
        $known = [];
        foreach (self::MUNICIPALITIES as $municipalities) {
            foreach (array_keys($municipalities) as $name) {
                foreach ($this->aliases($name) as $alias) {
                    $known[$alias] = true;
                }
            }
        }
        $total = 0;
        $places = [];
        foreach (($matches ?? UztVacancy::query()->available())->select('municipality')->cursor() as $vacancy) {
            $total++;
            $name = $vacancy->municipality;
            if (isset($known[$name])) {
                $places[$name] = ($places[$name] ?? 0) + 1;
            }
        }

        return ['total' => $total, 'places' => $places];
    }

    /** @return list<string> */
    private function aliases(string $name): array
    {
        $short = strtr($name, [' miesto' => ' m.', ' rajono' => ' r.']);

        return [$name.' sav.', $name.' savivaldybė', $short.' sav.'];
    }

    private function lithuania(): ?Country
    {
        return Country::query()->where('code', 'LT')->where('is_active', true)->first(['id']);
    }

    /** @return array<string,array{int,?int}> */
    private function locations(Country $country, ?int $regionId = null, bool $includeCities = true): array
    {
        $regions = Region::query()->whereBelongsTo($country)->where('is_active', true)
            ->whereIn('code', array_keys(self::MUNICIPALITIES))
            ->when($regionId !== null, fn (Builder $query) => $query->whereKey($regionId))->pluck('code', 'id');
        $cities = [];
        if ($includeCities && $regions->isNotEmpty()) {
            $names = [];
            foreach ($regions as $code) {
                foreach (self::MUNICIPALITIES[strtoupper($code)] ?? [] as $city) {
                    if ($city !== null) {
                        $names[] = $city;
                    }
                }
            }
            $records = City::query()->whereBelongsTo($country)->whereIn('region_id', $regions->keys())
                ->where(fn (Builder $query) => $query->whereIn('native_name', $names)->orWhereIn('name', $names))
                ->where('is_active', true)->where('type', 'city')->select(['id', 'region_id', 'native_name', 'name']);
            foreach ($records->cursor() as $record) {
                $name = $record->native_name ?: $record->name;
                // Ambiguous names cannot determine a city, even if the region is known.
                $cities[$record->region_id][$name] = array_key_exists($name, $cities[$record->region_id] ?? []) ? null : $record->id;
            }
        }
        $names = [];
        foreach ($regions as $id => $code) {
            foreach (self::MUNICIPALITIES[strtoupper($code)] ?? [] as $name => $city) {
                $target = [$id, $city === null ? null : ($cities[$id][$city] ?? null)];
                foreach ($this->aliases($name) as $alias) {
                    $names[$alias] = $target;
                }
            }
        }

        return $names;
    }
}
