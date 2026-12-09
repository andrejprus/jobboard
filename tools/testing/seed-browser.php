<?php

use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

$fixture = getenv('JOBBOARD_E2E_FIXTURE');
if (! $fixture || ! str_starts_with(basename($fixture), 'jobboard-e2e-')) {
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.sqlite.database') !== $fixture.'/database.sqlite') {
    exit(1);
}

$geography = require __DIR__.'/browser-geography.php';
$dataset = $fixture.'/geography';
$files = [];
foreach ($geography as $path => $records) {
    $target = $dataset.'/'.$path;
    File::ensureDirectoryExists(dirname($target));
    $json = json_encode($records, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    File::put($target, $json);
    $files[$path] = ['sha256' => hash('sha256', $json), 'records' => count($records)];
}
File::put($dataset.'/manifest.json', json_encode(['version' => 'browser-fixture-v1', 'files' => $files], JSON_THROW_ON_ERROR));
config(['geography.dataset_path' => $dataset]);
$app->make(DatabaseSeeder::class)->setContainer($app)->__invoke();

DB::table('managed_languages')->insertOrIgnore([
    'code' => 'ru', 'name' => 'Русский', 'active' => true, 'is_default' => false,
    'created_at' => now(), 'updated_at' => now(),
]);

$candidate = User::where('email', 'seeker@example.com')->firstOrFail();
$employer = User::where('email', 'employer@example.com')->firstOrFail();
$job = $employer->company->jobs()->firstOrFail();
$job->update(['title' => 'Platform Engineer E2E']);
$thread = Conversation::create([
    'employer_id' => $employer->id,
    'seeker_id' => $candidate->id,
    'job_listing_id' => $job->id,
    'company_id' => $employer->company->id,
    'company_bound' => true,
]);
foreach (range(1, 33) as $number) {
    $thread->messages()->create([
        'sender_id' => $number % 2 ? $employer->id : $candidate->id,
        'content' => 'Fixture hiring message '.$number,
    ]);
}
