<?php

namespace App\Actions\Geography;

use App\Exceptions\Geography\ImportGeographyPreview;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Services\Geography\ImportGeographyDataset;
use App\Support\Geography\GeographyNames;
use App\Support\Geography\ImportGeographyAttributes;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ImportGeographyAction
{
    private const LOOKUP_BATCH = 200;

    public function run(?string $path = null, bool $dryRun = false, ?Closure $seed = null, ?string $country = null, bool $missingOnly = false): array
    {
        $dataset = new ImportGeographyDataset($path, $country, $missingOnly);

        try {
            return DB::transaction(function () use ($dataset, $dryRun, $seed): array {
                $dataset->resetReport();
                if ($seed === null) {
                    $this->countries($dataset);
                    $this->regions($dataset);
                    $this->cities($dataset);
                } else {
                    $seed($dataset);
                }

                $report = $dataset->report();
                if ($dryRun) {
                    throw new ImportGeographyPreview($report);
                }
                DB::afterCommit(GeographyNames::invalidateCache(...));

                return $report;
            }, attempts: 5);
        } catch (ImportGeographyPreview $preview) {
            return $preview->report;
        }
    }

    public function countries(ImportGeographyDataset $dataset): void
    {
        $existing = Country::query()->get()->map(self::previousAttributes(...))->keyBy('code');
        $pending = [];
        foreach ($dataset->countries() as $code => $row) {
            $old = $existing->get($code);
            $attributes = ImportGeographyAttributes::country($row);
            $aliases = array_filter([$code, $attributes['code_alpha3'], $old?->legacy_code]);
            $attributes += ImportGeographyAttributes::names($row, $old, $aliases);
            $this->collect($dataset, $code, 'countries', $attributes, $old, $pending);
        }
        $this->write(Country::class, $pending);
    }

    public function regions(ImportGeographyDataset $dataset): void
    {
        $countries = $this->countriesByCode($dataset);
        foreach ($dataset->countries() as $code => $country) {
            $countryId = $countries->get($code)->id;
            $existing = Region::query()->where('country_id', $countryId)->get()->map(self::previousAttributes(...));
            $byCode = $existing->whereNotNull('code')->groupBy(fn (object $row) => strtoupper($row->code));
            $bySource = $existing->whereNotNull('source')->keyBy($this->rowIdentity(...));
            $legacyByName = $existing->where('source', 'legacy')->groupBy('search_name');
            $incoming = [];
            $byName = [];
            $identities = [];
            foreach ($dataset->regions($code) as $row) {
                $this->checkCountry($code, $row);
                $identity = ImportGeographyAttributes::region($row);
                $region = $identity['code'];
                $key = $this->identity($identity);
                if (isset($incoming[$region]) || isset($identities[$key])) {
                    throw new RuntimeException(__('runtime.geography.duplicate_region', ['country' => $code, 'region' => $region]));
                }
                $incoming[$region] = [$row, $identity];
                $identities[$key] = true;
                $name = GeographyNames::normalize(ImportGeographyAttributes::text($row, 'name', 255));
                $byName[$name] = 1 + ($byName[$name] ?? 0);
            }

            $pending = [];
            $claimedIds = [];
            foreach ($incoming as $region => [$row, $identity]) {
                $sameCode = $byCode->get($region, collect());
                if ($sameCode->count() > 1) {
                    throw new RuntimeException(__('runtime.geography.ambiguous_region', ['country' => $code, 'region' => $region]));
                }
                $old = $bySource->get($this->identity($identity)) ?? $sameCode->first();
                if ($old === null) {
                    $name = GeographyNames::normalize($row['name']);
                    $sameName = $legacyByName->get($name, collect());
                    if ($byName[$name] === 1 && $sameName->count() === 1) {
                        $old = $sameName->first();
                    }
                }
                if ($old !== null && isset($claimedIds[$old->id])) {
                    throw new RuntimeException(__('runtime.geography.existing_region', ['id' => $old->id]));
                }
                if ($old !== null) {
                    $claimedIds[$old->id] = true;
                    if ($old->code !== null && $old->code !== $region) {
                        $row['alternate_names'][] = $old->code;
                    }
                }

                $attributes = ['country_id' => $countryId, ...$identity];
                $row['labels'] = ImportGeographyAttributes::regionLabels($row, json_decode($old->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR));
                $attributes += ImportGeographyAttributes::names($row, $old, [$region]);
                $this->collect($dataset, $code, 'regions', $attributes, $old, $pending);
            }
            $this->write(Region::class, $pending);
        }
    }

    /** Refresh labels for existing source identities only, without importing cities or changing their parents. */
    public function regionLabels(ImportGeographyDataset $dataset): void
    {
        $countries = $this->countriesByCode($dataset);
        $existing = Region::query()->whereIn('country_id', $countries->pluck('id'))->orderBy('id')
            ->lockForUpdate()->get()->groupBy('country_id');
        $pending = [];
        foreach ($countries as $code => $country) {
            $regions = $existing->get($country->id, collect())->keyBy('code');
            foreach ($dataset->regions($code) as $row) {
                $this->checkCountry($code, $row);
                $identity = ImportGeographyAttributes::region($row);
                $region = $regions->get($identity['code']);
                if (! $region || $region->source !== $identity['source'] || $region->external_id !== $identity['external_id']) {
                    continue;
                }
                $labels = ImportGeographyAttributes::regionLabels($row, $region->labels ?? []);
                $changed = $labels != ($region->labels ?? []);
                if ($changed) {
                    $region->labels = $labels;
                    $region->search_aliases = GeographyNames::aliases(array_filter([
                        $region->native_name, ...array_values($labels), ...($region->alternate_names ?? []),
                        $region->code, $region->name,
                    ], is_string(...)));
                    $pending[] = [...$region->getAttributes(), 'updated_at' => now()];
                }
                $dataset->count($code, 'regions', $changed ? 'updated' : 'unchanged', $region->getAttributes(), false);
            }
        }
        $this->write(Region::class, $pending, ['labels', 'search_aliases', 'updated_at']);
    }

    public function cities(ImportGeographyDataset $dataset): void
    {
        $countries = $this->countriesByCode($dataset);
        $regions = Region::query()->whereIn('country_id', $countries->pluck('id'))->get(['id', 'country_id', 'code'])->map(self::previousAttributes(...))
            ->groupBy('country_id')->map(fn (Collection $rows): Collection => $rows->keyBy('code'));

        foreach ($dataset->countries() as $code => $row) {
            $country = $countries->get($code);
            $available = $regions->get($country->id, collect());
            $legacy = City::query()->where(['source' => 'legacy', 'country_id' => $country->id])->get()->map(self::previousAttributes(...))->groupBy('search_name');
            $legacyMatches = $legacy->isEmpty() ? [] : $this->legacyMatches($dataset, $code, $legacy, $available);
            $seenBySource = [];
            $chunk = [];
            foreach ($dataset->cities($code) as $record) {
                $this->checkCountry($code, $record);
                $identity = ImportGeographyAttributes::city($record);
                $regionCode = $record['region_code'] ?? null;
                if (! array_key_exists('region_code', $record)
                    || ($regionCode === null && ! $country->allows_direct_cities)
                    || ($regionCode !== null && (! is_string($regionCode) || ! $available->has($regionCode)))) {
                    $label = is_string($regionCode) ? $regionCode : '(none)';
                    throw new RuntimeException(__('runtime.geography.unknown_parent', ['country' => $code, 'parent' => $label, 'id' => $identity['external_id']]));
                }
                $source = $identity['source'];
                $externalId = $identity['external_id'];
                if (isset($seenBySource[$source][$externalId])) {
                    throw new RuntimeException(__('runtime.geography.duplicate_settlement', ['source' => $source, 'id' => $externalId, 'country' => $code]));
                }
                $seenBySource[$source][$externalId] = true;
                $chunk[$this->identity($identity)] = [$record, [
                    'country_id' => $country->id,
                    'region_id' => $regionCode === null ? null : $available->get($regionCode)->id,
                    ...$identity,
                ]];

                if (count($chunk) === self::LOOKUP_BATCH) {
                    $this->writeCities($dataset, $code, $chunk, $legacyMatches);
                    $chunk = [];
                }
            }

            if ($chunk !== []) {
                $this->writeCities($dataset, $code, $chunk, $legacyMatches);
            }
        }
    }

    private function countriesByCode(ImportGeographyDataset $dataset): Collection
    {
        $codes = array_keys($dataset->countries());
        $countries = Country::query()->whereIn('code', $codes)->get()->map(self::previousAttributes(...))->keyBy('code');
        if (count($codes) !== $countries->count()) {
            throw new RuntimeException(__('runtime.geography.run_country_seeder'));
        }

        return $countries;
    }

    private function checkCountry(string $code, array $row): void
    {
        if (($row['country_code'] ?? null) !== $code) {
            throw new RuntimeException(__('runtime.geography.wrong_country', ['country' => $code]));
        }
    }

    private function legacyMatches(ImportGeographyDataset $dataset, string $code, Collection $legacy, Collection $regions): array
    {
        $byName = [];
        $byRegion = [];
        $alternateByName = [];
        $alternateByRegion = [];
        foreach ($dataset->cities($code) as $row) {
            $name = GeographyNames::normalize(ImportGeographyAttributes::text($row, 'name', 255));
            $region = $regions->get($row['region_code'] ?? '')->id ?? 0;
            $identity = $this->identity($row);
            if ($legacy->has($name)) {
                $byName[$name][] = $identity;
                $byRegion[$name][$region][] = $identity;
            }
            foreach (ImportGeographyAttributes::alternateSearchNames($row) as $alternate) {
                if ($alternate !== $name && $legacy->has($alternate)) {
                    $alternateByName[$alternate][] = $identity;
                    $alternateByRegion[$alternate][$region][] = $identity;
                }
            }
        }

        $candidates = [];
        foreach ($legacy as $name => $rows) {
            foreach ($rows->groupBy(fn (object $row): int => (int) $row->region_id) as $region => $previous) {
                $matches = $byRegion[$name][$region] ?? $alternateByRegion[$name][$region] ?? [];
                if ($matches === [] && $rows->count() === 1) {
                    $matches = $byName[$name] ?? $alternateByName[$name] ?? [];
                }
                if ($previous->count() === 1 && count($matches) === 1) {
                    $candidates[$matches[0]][] = $previous->first();
                }
            }
        }

        $result = [];
        foreach ($candidates as $identity => $matches) {
            if (count($matches) === 1) {
                $result[$identity] = $matches[0];
            }
        }

        return $result;
    }

    private function writeCities(ImportGeographyDataset $dataset, string $country, array $chunk, array $legacy): void
    {
        $sources = [];
        foreach ($chunk as [, $row]) {
            $sources[$row['source']][] = $row['external_id'];
        }

        $existing = City::query()->where(function (Builder $conditions) use ($sources): void {
            foreach ($sources as $source => $ids) {
                $conditions->orWhere(fn (Builder $sourceRows): Builder => $sourceRows->where('source', $source)->whereIn('external_id', $ids));
            }
        })->get()->map(self::previousAttributes(...))->keyBy($this->rowIdentity(...));

        $pending = [];
        $corrections = [];
        foreach ($chunk as $key => [$record, $identity]) {
            $old = $existing->get($key) ?? ($legacy[$key] ?? null);
            if ($old !== null && (int) $old->country_id !== (int) $identity['country_id']) {
                throw new RuntimeException(__('runtime.geography.settlement_country_exists', ['source' => $identity['source'], 'id' => $identity['external_id']]));
            }

            $attributes = $identity + ImportGeographyAttributes::names($record, $old, array_filter([$old?->code]));
            $corrected = ! $dataset->missingOnly && $old !== null && $old->region_id !== $identity['region_id'];
            $this->collect($dataset, $country, 'cities', $attributes, $old, $pending, $corrected);
            if ($corrected) {
                $corrections[$old->id] = $identity['region_id'];
            }
        }

        $this->write(City::class, $pending);
        ImportGeographyCorrections::cities($corrections);
    }

    private function collect(ImportGeographyDataset $dataset, string $country, string $table, array $row, ?object $old, array &$pending, bool $corrected = false): void
    {
        $changed = $old === null || (! $dataset->missingOnly && array_diff_assoc($row, (array) $old) !== []);
        $dataset->count($country, $table, $old === null ? 'inserted' : ($changed ? 'updated' : 'unchanged'), $row, $corrected);
        if ($changed) {
            $pending[] = [
                'id' => $old?->id,
                ...$row,
                'created_at' => $old === null ? now() : $old->created_at,
                'updated_at' => now(),
            ];
        }
    }

    /** @param class-string<Country|Region|City> $model */
    private function write(string $model, array $rows, ?array $update = null): void
    {
        if ($rows === []) {
            return;
        }

        $columns = array_keys($rows[0]);
        $update ??= array_values(array_diff($columns, ['id', 'created_at']));
        // Keep batches compatible with SQLite configurations capped at 999 bind parameters.
        foreach (array_chunk($rows, intdiv(900, count($columns))) as $batch) {
            $model::query()->upsert($batch, ['id'], $update);
        }
    }

    private static function previousAttributes(Model $location): object
    {
        return (object) $location->getRawOriginal();
    }

    private function identity(array $row): string
    {
        return $row['source']."\0".$row['external_id'];
    }

    private function rowIdentity(object $row): string
    {
        return $row->source."\0".$row->external_id;
    }
}
