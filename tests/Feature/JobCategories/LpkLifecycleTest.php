<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\JobCategories\OccupationBranch;
use App\Models\JobCategories\OccupationTerm;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\ResumeVersion;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Queries\JobCategories\LpkCoverage;
use App\Services\JobCategories\LpkDataset;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LpkLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_and_recheck_direct_labels_sync_one_missing_value_and_export_zero_prefixed_codes(): void
    {
        $dataset = LpkDataset::read(LpkDataset::locales());
        $counts = $dataset->counts();
        $this->assertSame(0, Artisan::call('jobboard:lpk', ['--dry-run' => true]));
        $this->assertSame(0, OccupationTerm::query()->count());
        $this->assertSame(0, Artisan::call('jobboard:lpk', ['--apply' => true]));
        $this->assertSame(3088 * count(LpkDataset::locales()), OccupationTerm::query()->count());
        $this->assertSame(0, Artisan::call('jobboard:lpk', ['--check' => true, '--installed' => true]));

        $entry = ReferenceEntry::query()->fromLpk()->where('code', '011001')->sole();
        $labels = json_decode($entry->labels, true, flags: JSON_THROW_ON_ERROR);
        unset($labels['fr']);
        $labels['en'] = 'Commissioned military officer';
        $entry->forceFill(['labels' => json_encode($labels, flags: JSON_THROW_ON_ERROR)])->save();
        $this->assertSame(1, Artisan::call('jobboard:lpk', ['--installed' => true, '--check' => true]));
        $this->assertStringContainsString('fr:missing:011001', Artisan::output());
        $this->assertSame(0, Artisan::call('jobboard:lpk', ['--sync-missing' => true]));
        $sync = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $sync['updated']);
        $this->assertSame(0, $sync['added']);
        $this->assertSame(0, Artisan::call('jobboard:lpk', ['--installed' => true, '--export' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([], $report['issues']);
        $this->assertSame(array_fill_keys(LpkDataset::locales(), $counts), $report['coverage']);
        $record = collect($report['records']['professions'])->firstWhere('code', '011001');
        $this->assertSame('011001', $record['code']);
        $this->assertSame('0110', $record['parent']);
        $this->assertSame('Commissioned military officer', $record['labels']['en']);
        $this->assertSame($dataset->rows['professions']['011001']['labels']['fr'], $record['labels']['fr']);
    }

    public function test_incremental_sync_imports_missing_codes_and_leaves_existing_analogues_unlinked(): void
    {
        $dataset = LpkDataset::read(['lt', 'en']);
        $import = app(ImportLpkCatalog::class);
        $added = $dataset->rows['professions']['251204'];
        unset($dataset->rows['professions']['251204']);
        $import->run($dataset);
        $dataset->rows['professions']['251204'] = $added;
        $first = $import->run($dataset, missingOnly: true);
        $this->assertSame(1, $first['added']);
        $this->assertSame(3087, $first['skipped']);
        $report = app(LpkCoverage::class)->inspect($dataset, ['lt', 'en'], true, false);
        $this->assertSame([], $report['issues']);
        $this->assertSame(3088, $import->run($dataset, missingOnly: true)['skipped']);
        $occupation = ReferenceEntry::query()->fromLpk()->where('code', '251204')->sole();
        $occupation->sourceRecords()->delete();
        $this->assertSame(['professions:251204'], $import->run($dataset)['conflicts']);
        $this->assertFalse($occupation->sourceRecords()->exists());
    }

    public function test_derived_indexes_can_be_removed_and_recreated_on_fixtures_without_altering_existing_records(): void
    {
        $dataset = LpkDataset::read(['lt', 'en']);
        $import = app(ImportLpkCatalog::class);
        $import->run($dataset);
        $choice = CatalogOccupation::find('011001');
        $job = JobListing::factory()->forOccupation($choice)->published()->create();
        $profile = Profile::factory()->forOccupation($choice)->create();
        $work = ProfileEntry::factory()->forOccupation($choice)->create();
        $version = ResumeVersion::factory()->forOccupation($choice)->create();
        $this->assertSame('011001', $work->data['profession_code']);
        $this->assertSame('011001', $version->content['profession_code']);
        $this->assertSame(3, $profile->occupationReferences()->count());
        $this->assertSame($choice->ids['subcategory_id'], $job->jobFormDetails()->sole()->subcategory_id);

        $catalog = require database_path('migrations/2026_12_28_000010_index_occupation_catalog.php');
        $profiles = require database_path('migrations/2026_12_28_000011_index_candidate_occupations.php');
        $profiles->down();
        $catalog->down();
        $this->assertSame($choice->ids, $job->jobFormDetails()->sole()->data);
        $this->assertSame($choice->codes, $version->refresh()->content);
        $catalog->up();
        $profiles->up();
        $import->run($dataset);
        $this->assertSame(436, OccupationBranch::query()->count());
        $this->assertSame(6176, OccupationTerm::query()->count());
        $this->assertSame(3, $profile->occupationReferences()->count());
        $this->assertSame($choice->ids['subcategory_id'], $job->jobFormDetails()->sole()->subcategory_id);
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
    }

    public function test_saved_filter_keeps_ids_across_reimports_and_only_returns_matching_new_jobs_once(): void
    {
        $dataset = LpkDataset::read(['lt', 'en']);
        $import = app(ImportLpkCatalog::class);
        $import->run($dataset);
        $choice = CatalogOccupation::find('011001');
        $user = $this->seeker();
        Sanctum::actingAs($user);
        $api = '/api/v1/candidate/saved-searches';
        $this->postJson($api, ['title' => 'Mismatch', 'profession_code' => '251901', 'subcategory_code' => '2512'])->assertUnprocessable();
        $this->postJson($api, ['title' => 'Officers', ...$choice->codes])->assertCreated()
            ->assertJsonPath('data.filters.profession_id', $choice->ids['profession_id']);
        $this->travel(2)->seconds();
        $job = JobListing::factory()->forOccupation($choice)->published()->create();
        JobListing::factory()->forOccupation('021001')->published()->create();
        $import->run($dataset);
        $import->run($dataset);
        $this->getJson($api)->assertOk()->assertJsonPath('data.0.filters.subcategory_id', $choice->ids['subcategory_id']);
        $this->getJson('/api/v1/candidate/saved-matches')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $job->id)->assertJsonPath('data.0.profession.code', '011001')
            ->assertJsonPath('data.0.subcategory.code', '0110');
    }
}
