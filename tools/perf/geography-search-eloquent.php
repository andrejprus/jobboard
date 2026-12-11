<?php

declare(strict_types=1);

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Queries\Geography\SearchLocationsQuery;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (! $app->environment('testing')) {
    fwrite(STDERR, "Запустите замер с APP_ENV=testing.\n");
    exit(2);
}

config([
    'database.default' => 'geography_benchmark',
    'database.connections.geography_benchmark' => ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true],
    'cache.default' => 'array',
]);
if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException($kernel->output());
}

$country = Country::factory()->create();
$region = Region::factory()->for($country)->create();
$attributes = City::factory()->for($country)->for($region)->make()->getAttributes();
$queries = 0;
DB::listen(function (QueryExecuted $event) use (&$queries): void {
    if ($event->connectionName === 'geography_benchmark') {
        $queries++;
    }
});
$query = $app->make(SearchLocationsQuery::class);
$count = 0;
echo "cities,term,p50_ms,p95_ms,queries,matches\n";
foreach ([1000, 100000, 1000000] as $size) {
    while ($count < $size) {
        $ids = range($count + 1, min($count + 500, $size));
        City::query()->insert(array_map(function (int $id) use ($attributes): array {
            $term = $id % 10000 === 1 ? 'district aurora' : 'central place';

            return [...$attributes, 'name' => "Settlement $term $id", 'slug' => "synthetic-$id",
                'external_id' => "synthetic-$id", 'search_name' => "settlement $term $id", 'search_aliases' => " renamed $term $id "];
        }, $ids));
        $count = end($ids);
    }
    foreach (['district aur', 'renamed district', 'absent phrase'] as $term) {
        $durations = [];
        for ($run = 0; $run <= 20; $run++) {
            $queries = 0;
            $start = hrtime(true);
            $page = $query->search(['kind' => 'city', 'q' => $term, 'page' => 1, 'per_page' => 20], false);
            if ($run > 0) {
                $durations[] = (hrtime(true) - $start) / 1e6;
            }
        }
        sort($durations);
        printf("%d,%s,%.3f,%.3f,%d,%d\n", $size, $term, $durations[9], $durations[18], $queries, $page->total());
        fflush(STDOUT);
    }
}
