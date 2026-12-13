<?php

namespace App\Services\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;

final class PartnerLocation
{
    private ?PartnerFeed $loaded = null;

    private ?int $countryId = null;

    /** @var array<string, int|null> */
    private array $regions = [];

    /** @var array<string, string> */
    private array $counties = [];

    /** @var array<string, int|list<int>> */
    private array $cities = [];

    /** @var array<int, int|null> */
    private array $parents = [];

    /** @return array{country_id: ?int, region_id: ?int, city_id: ?int} */
    public function resolve(PartnerFeed $feed, ?string $location): array
    {
        if ($this->loaded !== $feed) {
            $this->load($feed);
        }
        $result = ['country_id' => $this->countryId, 'region_id' => null, 'city_id' => null];
        if (! $this->countryId || ! filled($location)) {
            return $result;
        }

        $parts = array_map('trim', explode(',', mb_strtolower($location)));
        $end = last($parts);
        if ($feed === PartnerFeed::Nva) {
            // Latvian addresses end with the city or a municipality ("nov.") and optionally a parish ("pag.").
            $region = preg_replace('/\s+nov\.?$/u', ' novads', $end);
            $parts = array_reverse($parts);
        } else {
            // JobStream municipalities follow the SCB division, not GeoNames' numeric county codes.
            $region = $this->counties[$end] ?? $end;
        }
        $regionKey = mb_strtolower($region);
        if (! array_key_exists($regionKey, $this->regions)) {
            $regionKey = '~'.GeographyNames::normalize($region);
        }
        $regionId = $this->regions[$regionKey] ?? null;
        // A missing or ambiguous parent must not make an unrelated namesake eligible.
        if ($regionId === null && (array_key_exists($regionKey, $this->regions)
            || isset($this->counties[$end]) || preg_match('/\s(?:novads|län)$/iu', $region))) {
            return $result;
        }
        $result['region_id'] = $regionId;
        foreach ($parts as $part) {
            if ($part === '' || preg_match('/\s(?:nov(?:ads)?|pag(?:asts)?|län)\.?$/u', $part)) {
                continue;
            }
            $candidates = $this->cities[$part] ?? $this->cities['~'.GeographyNames::normalize($part)] ?? [];
            $ids = (array) $candidates;
            if ($regionId !== null) {
                $ids = array_filter($ids, fn (int $id) => $this->parents[$id] === $regionId);
            }
            if (count($ids) === 1) {
                $id = reset($ids);

                return ['country_id' => $this->countryId, 'region_id' => $this->parents[$id], 'city_id' => $id];
            }
            if ($ids || $feed === PartnerFeed::JobStream) {
                break;
            }
        }

        return $result;
    }

    private function load(PartnerFeed $feed): void
    {
        $this->regions = $this->counties = $this->cities = $this->parents = [];
        $country = Country::query()->where('code', $feed->value)->where('is_active', true)->first();
        $this->countryId = $country?->getKey();
        if ($country !== null) {
            $regions = $country->regions()->where('is_active', true)->get();
            foreach ($regions as $region) {
                // A municipality alias may also be the primary name of a separate city-region, e.g. Jelgava.
                $names = [$region->name, $region->native_name];
                $keys = [mb_strtolower($region->name), mb_strtolower($region->native_name ?? '')];
                foreach ([...$names, ...($region->labels ?? []), ...($region->alternate_names ?? [])] as $name) {
                    if (is_string($name) && $name !== '') {
                        $keys[] = '~'.GeographyNames::normalize($name);
                    }
                }
                foreach (array_unique(array_filter($keys)) as $key) {
                    $this->regions[$key] = array_key_exists($key, $this->regions) && $this->regions[$key] !== $region->id ? null : $region->id;
                }
            }
            if ($feed === PartnerFeed::JobStream) {
                $map = File::json(database_path('data/geography/SE/municipalities.json'), JSON_THROW_ON_ERROR);
                foreach ($map['counties'] as $name => $municipalities) {
                    foreach ($municipalities as $municipality) {
                        // Keep significant diacritics (for example Habo and Håbo).
                        $this->counties[mb_strtolower($municipality)] = $name;
                    }
                }
            }
            $cities = City::query()->whereBelongsTo($country)->where('is_active', true)
                ->where(static function (Builder $query) use ($country, $regions): void {
                    $query->whereIn('region_id', $regions->modelKeys());
                    if ($country->allows_direct_cities) {
                        $query->orWhereNull('region_id');
                    }
                })->select(['id', 'region_id', 'name', 'native_name', 'search_name', 'search_aliases']);
            foreach ($cities->cursor() as $city) {
                $this->parents[$city->id] = $city->region_id;
                // Exact spellings outrank transliterations. Skara and Skåra are distinct places in the same county.
                $names = [mb_strtolower($city->name), mb_strtolower($city->native_name ?? '')];
                $aliases = explode(' | ', trim((string) $city->getAttribute('search_aliases')));
                foreach (array_filter([$city->search_name, ...$aliases]) as $alias) {
                    $names[] = '~'.$alias;
                }
                foreach (array_unique(array_filter($names)) as $key) {
                    $this->cities[$key] = isset($this->cities[$key]) ? [...(array) $this->cities[$key], $city->id] : $city->id;
                }
            }
        }
        $this->loaded = $feed;
    }
}
