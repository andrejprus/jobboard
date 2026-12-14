<?php

use App\Actions\Applications\SubmitApplication;
use App\Data\Applications\ApplicationSubmission;
use App\Enums\Jobs\JobStatus;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\Settings\ProfileAudience;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Localization\ManagedLocale;
use App\Models\Messaging\Conversation;
use App\Models\Resumes\Resume;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Settings\PlatformSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Settings\CandidatePrivacy;
use Database\Seeders\DevelopmentSeeder;
use Database\Seeders\ProfessionalTaxonomySeeder;
use Database\Seeders\PublicPoliciesSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

$fixture = getenv('JOBBOARD_E2E_FIXTURE');
if (! $fixture || ! str_starts_with(basename($fixture), 'jobboard-e2e-')) {
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
// A console exception must fail setup instead of starting a partially seeded server.
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, (string) $exception.PHP_EOL);
    exit(1);
});
if (config('database.connections.sqlite.database') !== $fixture.'/database.sqlite') {
    exit(1);
}

$geography = require __DIR__.'/browser-geography.php';
if ($app->environment('testing') && getenv('JOBBOARD_E2E_SWEDEN') === '1') {
    $geography['countries.json'][] = [
        'code' => 'SE', 'code_alpha3' => 'SWE', 'name' => 'Sweden', 'native_name' => 'Sverige',
        'phone_code' => '+46', 'labels' => ['en' => 'Sweden'],
    ];
    $geography['SE/regions.json'] = [];
    $geography['SE/cities.json'] = [];
}
if ($app->environment('testing') && getenv('JOBBOARD_E2E_LARGE_REGION') === '1') {
    for ($index = 1; $index <= 1024; $index++) {
        $geography['LT/cities.json'][] = [
            'country_code' => 'LT', 'region_code' => 'LT-VL', 'name' => 'Village '.$index,
            'type' => 'city', 'source' => 'fixture', 'external_id' => 'large-region-'.$index,
        ];
    }
}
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
$app->make(DevelopmentSeeder::class)->setContainer($app)->__invoke();
if ($app->environment('testing') && getenv('JOBBOARD_E2E_OCCUPATIONS') === '1') {
    $app->make(ProfessionalTaxonomySeeder::class)->setContainer($app)->__invoke(['includeLpk' => false]);

    // Give the quality view one reproducible translation gap in this isolated installation.
    $backend = ReferenceEntry::query()->where('kind', 'professions')->where('code', 'backend-developer')->sole();
    $descriptions = json_decode($backend->description_labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);
    unset($descriptions['fr']);
    $backend->forceFill(['description_labels' => json_encode($descriptions, JSON_THROW_ON_ERROR)])->save();
}
foreach ($geography['countries.json'] as $fixtureCountry) {
    if (isset($fixtureCountry['phone_code'])) {
        Country::query()->where('code', $fixtureCountry['code'])->update(['phone_code' => $fixtureCountry['phone_code']]);
    }
}
if ($app->environment('testing') && getenv('JOBBOARD_E2E_DATASET_SYNC') === '1') {
    PlatformSetting::set('maintenance_banner', 'Dataset repair fixture');
    PlatformSetting::query()->where('key', 'ui_home_companies')->delete();
}

ManagedLocale::query()->insertOrIgnore([
    'code' => 'ru', 'name' => 'Русский', 'active' => true, 'is_default' => false,
    'created_at' => now(), 'updated_at' => now(),
]);
$app->make(PublicPoliciesSeeder::class)->setContainer($app)->__invoke();
User::factory()->create(['email' => 'password-recovery@example.test']);
$resetTokens = new class extends Model
{
    public function getTable(): string
    {
        return config('auth.passwords.'.config('auth.defaults.passwords').'.table');
    }
};
$resetTokens->newQuery()->insert([
    'email' => 'password-recovery@example.test', 'token' => Hash::make(str_repeat('a', 64)), 'created_at' => now(),
]);

$candidate = User::where('email', 'seeker@example.com')->firstOrFail();
// The dashboard scenario needs an incomplete introduction to exercise the editor link.
$profile = $candidate->careerProfile()->firstOrFail();
$profile->update(['data' => array_diff_key($profile->data, array_flip(['about', 'about_document']))]);
$employer = User::where('email', 'employer@example.com')->firstOrFail();
$teamEmployer = User::factory()->employer()->create([
    'name' => 'Asta Recruiter', 'email' => 'team-employer@example.com', 'password' => 'password', 'preferred_locale' => 'en',
]);
Company::factory()->for($teamEmployer)->create(['name' => 'Independent Recruiting Browser Company']);
$job = $employer->company->jobs()->firstOrFail();
$employer->company->forceFill(['verified_at' => now()])->save();
$published = ['status' => JobStatus::Active, 'moderation_status' => ModerationStatus::Approved, 'is_draft' => false, 'published_at' => now()];
$job->forceFill([
    ...$published,
    'title' => 'Platform Engineer E2E', 'country' => 'LT', 'city' => 'Vilnius', 'location' => 'Vilnius',
    'salary_range' => '2,500.01 – 3,200 EUR monthly', 'currency' => 'EUR',
])->save();
$vilnius = City::query()->where('name', 'Vilnius')->firstOrFail();
$references = $app->make(ReferenceCatalog::class);
$category = $references->write('categories', $job->category_id, ['active' => true]);
$subcategory = $references->write('subcategories', null, ['name' => 'Platform infrastructure', 'parent_id' => $category->registry_id]);
$references->write('professions', null, ['name' => 'Platform Engineer', 'parent_id' => $subcategory->id]);
$job->jobFormDetails()->updateOrCreate([], ['data' => [
    'subcategory_id' => $subcategory->id,
    'work_format' => 'hybrid', 'career_level' => 'senior', 'summary' => 'Build accessible hiring tools.',
    'responsibilities' => ['Design reliable platform services.'],
    'requirements' => ['Commercial PHP experience.'],
    'preferred_qualifications' => ['Experience with accessible interfaces.'],
    'education_level' => 'bachelor',
    'languages' => [['language' => 'en', 'level' => 'C1', 'required' => true]],
    'location' => [
        'country' => 'LT', 'city_name' => 'Vilnius', 'region_id' => $vilnius->region_id,
        'city_id' => $vilnius->id, 'relocation' => true,
    ],
    'conditions' => ['schedule' => 'Monday to Friday', 'weekly_hours' => 40, 'contract_type' => 'permanent'],
    'benefits' => ['Professional development budget'],
    'hiring_process' => 'Meet the team and review a practical task.',
    'contact' => ['name' => 'Recruiting team', 'email' => 'hiring@example.test', 'visibility' => 'public'],
    'salary' => ['visible' => true, 'min' => '2500.01', 'max' => '3200', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross'],
]]);
$related = $employer->company->jobs()->whereKeyNot($job->id)->firstOrFail();
$related->forceFill([...$published, 'title' => 'Infrastructure Specialist E2E', 'category_id' => $job->category_id])->save();
$seoOwner = User::factory()->employer()->create(['email' => 'seo-owner@example.test']);
$seoCompany = Company::factory()->for($seoOwner)->create(['name' => 'Search Fixture Studio', 'slug' => 'search-fixture-studio']);
$developer = ReferenceEntry::query()->fromLpk()->where('code', '251203')->with('parent.parent')->sole();
$seoJob = JobListing::factory()->published()->for($seoCompany)->create([
    'category_id' => $developer->parent->parent->native_id, 'job_type_id' => $job->job_type_id, 'slug' => 'seo-fixture-engineer',
    'title' => 'Search Fixture Engineer', 'description' => 'Build accessible applications for the public sector.',
    'country' => 'LT', 'city' => 'Vilnius', 'location' => 'Vilnius',
]);
$seoJob->jobFormDetails()->updateOrCreate([], ['data' => [
    'profession_id' => $developer->id, 'subcategory_id' => $developer->parent->id,
    'work_format' => 'hybrid',
    'responsibilities' => ['Write semantic HTML for public services.'],
    'requirements' => ['Experience delivering accessible web applications.'],
    'location' => ['country' => 'LT', 'city_name' => 'Vilnius', 'region_id' => $vilnius->region_id, 'city_id' => $vilnius->id],
    'application' => ['method' => 'external', 'external_url' => 'https://example.test/engineering/apply'],
]]);
JobListing::factory()->published()->for($seoCompany)->create([
    'category_id' => $job->category_id, 'job_type_id' => $job->job_type_id,
    'slug' => 'seo-fixture-design-engineer', 'title' => 'Search Fixture Design Engineer',
    'description' => 'Design accessible digital public services.', 'country' => 'LT', 'city' => 'Vilnius',
]);
SavedSearch::query()->create([
    'user_id' => $candidate->id, 'title' => 'Infrastructure watch', 'filters' => ['q' => 'Infrastructure Specialist E2E'],
    'created_at' => now()->subDay(),
]);
$job->skills()->syncWithoutDetaching([Skill::query()->where('name', 'Laravel')->value('id')]);
if (getenv('JOBBOARD_E2E_VISUAL_ROUTES') === '1') {
    $visualLocale = getenv('JOBBOARD_E2E_VISUAL_LOCALE');
    if ($visualLocale && $visualLocale !== 'en') {
        User::query()->whereIn('email', ['seeker@example.com', 'employer@example.com', 'admin@example.com'])
            ->update(['preferred_locale' => $visualLocale]);
    }
    EditorialPublication::query()->insert([
        ['slug' => 'faq', 'locale' => 'en', 'title' => 'Questions about JobBoard', 'body' => 'Find answers about finding and applying for jobs.',
            'published_at' => now(), 'created_at' => now(), 'updated_at' => now()],
    ]);
    CandidatePrivacy::update($candidate, ['profile_audience' => ProfileAudience::Public->value]);
    $resume = Resume::query()->where('user_id', $candidate->id)->first();
    if ($resume === null) {
        fwrite(STDERR, "The browser route fixture requires a seeded resume.\n");
        exit(1);
    }
    $application = $app->make(SubmitApplication::class)->handle($candidate, (string) $job->id, new ApplicationSubmission(
        coverLetter: 'I develop accessible hiring tools and would like to discuss this position.',
        resumeId: $resume->id,
    ));
    if (! $application instanceof Application) {
        fwrite(STDERR, "The browser route fixture requires a visible application.\n");
        exit(1);
    }
}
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
