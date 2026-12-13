<?php

namespace App\Queries\Jobs;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Eloquent\Builder;

final class UztGeography
{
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

    /**
     * The same active scope and municipality keys as the search, with one streamed
     * projection for the entire tree. Memory is bounded by the location dictionary.
     *
     * @return array{countries: array<int,int>, regions: array<int,int>, cities: array<int,int>}
     */
    public function counts(): array
    {
        $counts = ['countries' => [], 'regions' => [], 'cities' => []];
        $country = $this->lithuania();
        if (! $country) {
            return $counts;
        }
        $locations = $this->locations($country);
        foreach (UztVacancy::query()->available()->select('municipality')->cursor() as $vacancy) {
            $counts['countries'][$country->id] = ($counts['countries'][$country->id] ?? 0) + 1;
            [$region, $city] = $locations[$vacancy->municipality] ?? [null, null];
            if ($region !== null) {
                $counts['regions'][$region] = ($counts['regions'][$region] ?? 0) + 1;
            }
            if ($city !== null) {
                $counts['cities'][$city] = ($counts['cities'][$city] ?? 0) + 1;
            }
        }

        return $counts;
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
            $records = City::query()->whereBelongsTo($country)->whereIn('region_id', $regions->keys())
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
                $names[$name.' sav.'] = $names[$name.' savivaldybė'] = $target;
                $short = strtr($name, [' miesto' => ' m.', ' rajono' => ' r.']);
                $names[$short.' sav.'] = $target;
            }
        }

        return $names;
    }
}
