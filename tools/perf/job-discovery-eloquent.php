<?php

declare(strict_types=1);

use App\Enums\Jobs\JobDiscoveryKind;
use App\Http\Resources\Jobs\JobDiscoveryResource;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Queries\Jobs\PublicJobDiscovery;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config(['database.default' => 'discovery_benchmark', 'database.connections.discovery_benchmark' => [
    'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
]]);
if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException($kernel->output());
}

$country = Country::query()->where('code', 'LT')->firstOrFail();
$region = Region::factory()->for($country)->create();
$city = City::factory()->for($country)->for($region)->create();
$categories = Category::factory()->count(32)->create();
$skills = Skill::factory()->count(40)->create();
$template = JobListing::factory()->published()->createQuietly(['country' => 'LT', 'city' => $city->name]);
$request = Request::create('/api/v1/public/job-discovery/categories');
$discovery = $app->make(PublicJobDiscovery::class);
$cases = [
    'taxonomy' => [JobDiscoveryKind::Categories, $categories->first()->id],
    'country' => [JobDiscoveryKind::Countries, $country->id],
    'city' => [JobDiscoveryKind::Cities, $city->id],
];
$queries = 0;
$models = 0;
DB::listen(function (QueryExecuted $event) use (&$queries): void {
    if ($event->connectionName === 'discovery_benchmark') {
        $queries++;
    }
});
$app['events']->listen('eloquent.retrieved: *', function () use (&$models): void {
    $models++;
});

echo "jobs,scenario,p50_ms,p95_ms,peak_kib,queries,models,bytes\n";
$created = 1;
foreach ([100, 1000, 10000] as $size) {
    Model::withoutEvents(function () use ($size, &$created, $categories, $skills, $template, $region, $city): void {
        while ($created < $size) {
            $range = range($created + 1, min($size, $created + 200));
            JobListing::query()->insert(array_map(function (int $number) use ($template, $categories): array {
                $attributes = $template->getAttributes();
                unset($attributes['id']);

                return [...$attributes, 'title' => 'Benchmark position '.$number, 'slug' => 'benchmark-'.$number,
                    'category_id' => $categories[$number % $categories->count()]->id];
            }, $range));
            $jobs = JobListing::query()->where('id', '>', $created)->limit(count($range))->orderBy('id')->get(['id']);
            JobFormDetails::query()->insert($jobs->map(fn (JobListing $job): array => [
                'job_id' => $job->id, 'data' => json_encode(['location' => ['country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id]], JSON_THROW_ON_ERROR),
            ])->all());
            foreach ($jobs as $job) {
                $job->skills()->attach($skills->slice($job->id % 35, 6)->modelKeys());
            }
            $created += count($range);
        }
    });

    foreach ($cases as $name => [$kind, $id]) {
        $samples = [];
        for ($run = 0; $run < 21; $run++) {
            $queries = $models = 0;
            memory_reset_peak_usage();
            $memory = memory_get_usage();
            $start = hrtime(true);
            $result = $discovery->page($kind, $discovery->context($kind, $id), 1);
            $bytes = strlen((new JobDiscoveryResource($result))->response($request)->getContent());
            $sample = [(hrtime(true) - $start) / 1e6, (memory_get_peak_usage() - $memory) / 1024, $queries, $models, $bytes];
            if ($run !== 0) {
                $samples[] = $sample;
            }
            unset($result);
        }
        usort($samples, fn (array $a, array $b): int => $a[0] <=> $b[0]);
        [$median, $peak, $queryCount, $modelCount, $responseBytes] = $samples[9];
        printf("%d,%s,%.3f,%.3f,%.1f,%d,%d,%d\n", $size, $name, $median, $samples[18][0], $peak, $queryCount, $modelCount, $responseBytes);
    }
}
