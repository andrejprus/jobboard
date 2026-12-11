<?php

declare(strict_types=1);

use App\Enums\Jobs\JobDiscoveryKind;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Builder;
use Pdo\Sqlite;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

/** @var array<string, array{string, string}> */
const GEOGRAPHY_CONTROL_CITIES = [
    'Vilnius' => ['LT', 'LT-VL'],
    'Kaunas' => ['LT', 'LT-KU'],
    'Klaipėda' => ['LT', 'LT-KL'],
    'Warszawa' => ['PL', 'PL-14'],
    'München' => ['DE', 'DE-BY'],
];

function geographyReadOnly(string $database): Manager
{
    $path = realpath($database);
    if ($path === false || ! is_file($path)) {
        throw new RuntimeException("Installed database does not exist: {$database}");
    }

    $sqlite = new Manager;
    $sqlite->addConnection([
        'driver' => 'sqlite',
        'database' => $path,
        'prefix' => '',
        'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY],
        'busy_timeout' => 5000,
        'transaction_mode' => 'DEFERRED',
    ]);
    $sqlite->bootEloquent();

    return $sqlite;
}

function requireGeography(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

/** @return array<string|int, mixed> */
function readGeographyJson(string $path): array
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException("Could not read geography release file: {$path}");
    }

    return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
}

function releaseGeographyFile(string $directory, array $files, string $filename): string
{
    $path = $directory.'/'.$filename;
    $expected = $files[$filename]['sha256'] ?? null;
    requireGeography(is_file($path), "Missing geography release file: {$filename}");
    $checksum = hash_file('sha256', $path);
    requireGeography(is_string($expected) && is_string($checksum) && hash_equals($expected, $checksum), "Checksum mismatch: {$filename}");

    return $path;
}

/** @return iterable<array<string, mixed>> */
function streamGeographyRows(string $filename): iterable
{
    if (! str_ends_with($filename, '.jsonl')) {
        yield from readGeographyJson($filename);

        return;
    }

    $stream = fopen($filename, 'r');
    if ($stream === false) {
        throw new RuntimeException("Could not read geography release file: {$filename}");
    }
    try {
        while (($line = fgets($stream)) !== false) {
            yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        }
    } finally {
        fclose($stream);
    }
}

/** @return array<string, string|null> */
function expectedGeographyParents(string $directory, array $files, string $filename, string $country, string $parent): array
{
    $expected = [];
    foreach (streamGeographyRows(releaseGeographyFile($directory, $files, $filename)) as $row) {
        $key = json_encode([$row['source'], (string) $row['external_id']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        requireGeography($row['country_code'] === $country && ! array_key_exists($key, $expected), "Unexpected or duplicate entry {$key} in {$filename}");
        $expected[$key] = $row[$parent];
    }
    requireGeography(count($expected) === $files[$filename]['records'], "Wrong record count in {$filename}");

    return $expected;
}

/** @param iterable<Region|City> $installed */
function verifyGeographyParents(array $expected, iterable $installed, string $parentKey, string $scope): int
{
    $extras = 0;
    foreach ($installed as $row) {
        $source = $row->getRawOriginal('source');
        $externalId = $row->getRawOriginal('external_id');
        $key = json_encode([$source, $externalId], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (! array_key_exists($key, $expected)) {
            $extras++;

            continue;
        }

        $parent = $row->getAttribute($parentKey);
        $known = $expected[$key];
        requireGeography($parent === $known, "{$scope}: {$source}:{$externalId} should be linked to ".($known ?? 'None').', found '.($parent ?? 'None'));
        unset($expected[$key]);
    }
    if ($expected !== []) {
        [$source, $externalId] = json_decode(array_key_first($expected), true, flags: JSON_THROW_ON_ERROR);
        throw new RuntimeException($scope.': missing '.count($expected)." release records, including {$source}:{$externalId}");
    }

    return $extras;
}

function verifyGeographyIntegrity(): void
{
    requireGeography(! ReferenceEntry::query()->whereIn('kind', [JobDiscoveryKind::Countries, JobDiscoveryKind::Regions, JobDiscoveryKind::Cities])->exists(),
        'Geography still exists in the generic reference catalog');
    requireGeography(! Region::query()->doesntHave('country')->exists(), 'A region refers to a missing country');
    $city = new City;
    requireGeography(! City::query()->where(fn (Builder $integrity) => $integrity->doesntHave('country')
        ->orWhere(fn (Builder $region) => $region->whereNotNull('region_id')->doesntHave('region'))
        ->orWhereHas('region', fn (Builder $region) => $region->whereColumn(
            $region->getModel()->qualifyColumn('country_id'), '<>', $city->qualifyColumn('country_id'),
        )))->exists(), 'A settlement has an invalid country or region reference');
    requireGeography(! City::query()->whereNull('region_id')->whereRelation('country', 'allows_direct_cities', false)->exists(),
        'A regional country contains a settlement without a region');
}

function verifyInstalledGeography(string $database, string $directory): void
{
    $sqlite = geographyReadOnly($database);
    $files = readGeographyJson($directory.'/manifest.json')['files'];
    $releaseCountries = readGeographyJson(releaseGeographyFile($directory, $files, 'countries.json'));
    $codes = array_column($releaseCountries, 'code');
    requireGeography(count($codes) === $files['countries.json']['records'] && count(array_unique($codes)) === count($releaseCountries),
        'Wrong record count or duplicate country in countries.json');
    sort($codes);
    foreach ($codes as $code) {
        requireGeography(is_string($code) && preg_match('/\A[A-Z]{2}\z/D', $code) === 1, 'Invalid country code in geography release');
    }

    $sqlite->getDatabaseManager()->connection()->transaction(static function () use ($directory, $files, $codes): void {
        verifyGeographyIntegrity();
        $countries = Country::query()->select(['id', 'code'])->withCount(['regions', 'cities', 'directCities'])->get()->keyBy('code');
        $missing = array_diff($codes, $countries->keys()->all());
        requireGeography($missing === [], 'Missing installed countries: '.implode(', ', $missing));

        $extraRegions = 0;
        $extraCities = 0;
        foreach ($codes as $code) {
            $country = $countries->get($code);
            $regions = $country->regions()->select(['id', 'source', 'external_id', 'code'])->lazyById(2000);
            $regionFile = "{$code}/regions.json";
            $extraRegions += verifyGeographyParents(expectedGeographyParents($directory, $files, $regionFile, $code, 'code'),
                $regions, 'code', "{$code} regions");

            $cities = City::query()->whereBelongsTo($country)->select(['id', 'source', 'external_id'])
                ->withAggregate('region as parent_code', 'code')->lazyById(2000);
            $cityFile = isset($files["{$code}/cities.jsonl"]) ? "{$code}/cities.jsonl" : "{$code}/cities.json";
            $extraCities += verifyGeographyParents(expectedGeographyParents($directory, $files, $cityFile, $code, 'region_code'),
                $cities, 'parent_code', "{$code} settlements");
        }
        foreach (GEOGRAPHY_CONTROL_CITIES as $name => [$country, $region]) {
            $matched = City::query()->where(['name' => $name, 'type' => 'city'])
                ->whereHas('region', fn (Builder $regions) => $regions->where('code', $region)->whereRelation('country', 'code', $country))
                ->exists();
            requireGeography($matched, "Missing or misassigned control city {$name}");
        }

        $totalCountries = $countries->count();
        $totalRegions = $countries->sum('regions_count');
        $totalCities = $countries->sum('cities_count') + $countries->sum('direct_cities_count');
        echo "Installed geography verified: {$totalCountries} countries, {$totalRegions} regions, {$totalCities} settlements\n";
        $outside = $countries->filter(static fn (Country $country): bool => ! in_array($country->code, $codes, true));
        if ($extraRegions !== 0 || $extraCities !== 0 || $outside->isNotEmpty()) {
            $outsideCountries = $outside->count();
            $outsideRegions = $extraRegions + $outside->sum('regions_count');
            $outsideCities = $extraCities + $outside->sum('cities_count') + $outside->sum('direct_cities_count');
            echo "Outside release: {$outsideCountries} countries, {$outsideRegions} regions, {$outsideCities} settlements\n";
        }
    });
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $arguments = $_SERVER['argv'] ?? [];
        requireGeography(count($arguments) === 3, 'Usage: php verify-installed-eloquent.php database release-directory');
        verifyInstalledGeography($arguments[1], $arguments[2]);
    } catch (Throwable $failure) {
        fwrite(STDERR, $failure->getMessage().PHP_EOL);
        exit(1);
    }
}
