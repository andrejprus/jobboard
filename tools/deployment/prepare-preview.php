<?php

declare(strict_types=1);

use App\Models\Companies\Company;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Seeders\GeographySeeder;
use Database\Seeders\IconRegistrySeeder;
use Database\Seeders\JobDetailSectionsSeeder;
use Database\Seeders\PlatformThemeSeeder;
use Database\Seeders\PublicPoliciesSeeder;
use Database\Seeders\SeoSettingsSeeder;
use Database\Seeders\SeoTemplatesSeeder;
use Database\Seeders\SystemLanguagesSeeder;
use Database\Seeders\SystemReferencesSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$folder = getenv('JOBBOARD_E2E_FIXTURE');
if (! $folder || realpath($folder) !== $folder || dirname($folder) !== realpath(sys_get_temp_dir())
    || ! preg_match('/^jobboard-e2e-[\w-]+$/D', basename($folder))
    || @file_get_contents($folder.'/.jobboard-test-fixture') !== "browser\n"
    || file_exists($folder.'/.jobboard-preview-source')) {
    exit(1);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, get_class($failure).' '.basename($failure->getFile()).' '.$failure->getLine()."\n");
    exit(1);
});
if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(app('db')->connection()->getDatabaseName()) !== $folder.'/database.sqlite'
    || realpath(storage_path()) !== $folder.'/storage' || User::query()->exists()) {
    exit(1);
}

$dataset = $folder.'/geography';
$files = [];
foreach (require dirname(__DIR__).'/testing/browser-geography.php' as $path => $records) {
    $target = $dataset.'/'.$path;
    File::ensureDirectoryExists(dirname($target));
    $json = json_encode($records, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    File::put($target, $json);
    $files[$path] = ['sha256' => hash('sha256', $json), 'records' => count($records)];
}
File::put($dataset.'/manifest.json', json_encode(['version' => 'browser-fixture-v1', 'files' => $files], JSON_THROW_ON_ERROR));
config(['geography.dataset_path' => $dataset]);
foreach ([
    SystemSettingsSeeder::class, SystemLanguagesSeeder::class, IconRegistrySeeder::class, PlatformThemeSeeder::class,
    JobDetailSectionsSeeder::class, SeoSettingsSeeder::class, SeoTemplatesSeeder::class, SystemReferencesSeeder::class,
    GeographySeeder::class, PublicPoliciesSeeder::class,
] as $seeder) {
    $app->make($seeder)->setContainer($app)->__invoke();
}
$accounts = [];
$profiles = [];
foreach (['admin' => 'admin', 'candidate' => 'seeker', 'employer' => 'employer'] as $role => $method) {
    $accounts[$role] = ['email' => $role.'@preview.invalid', 'password' => bin2hex(random_bytes(10))];
    $profiles[$role] = User::factory()->{$method}()->demo()->create([
        'name' => 'Demo '.ucfirst($role), 'email' => $accounts[$role]['email'],
        'password' => Hash::make($accounts[$role]['password'], ['rounds' => 12]), 'remember_token' => null,
    ]);
}
$company = Company::factory()->for($profiles['employer'])->verified()->minimal()->create([
    'name' => 'Pavyzdžio studija', 'slug' => 'pavyzdzio-studija',
]);
JobListing::factory()->for($company)->published()->create([
    'title' => 'Dizaineris', 'slug' => 'dizaineris', 'location' => 'Vilnius',
    'description' => 'Kurkite svetainių dizainą, rengkite prototipus ir kartu su komanda išbandykite sukurtus sprendimus.',
    'salary_range' => '2 000–2 500 €', 'job_type_id' => JobType::query()->firstOrFail()->getKey(),
]);
if (User::query()->count() !== 3 || User::query()->where('is_demo', true)->count() !== 3) {
    exit(1);
}
$ready = ['version' => 1, 'host' => 'jobboard.prus.dev', 'generation' => bin2hex(random_bytes(16)), 'accounts' => $accounts];
umask(0077);
$marker = fopen($folder.'/.jobboard-preview-source', 'xb');
if (! $marker || ! fwrite($marker, json_encode($ready, JSON_THROW_ON_ERROR)) || ! fclose($marker)) {
    exit(1);
}
