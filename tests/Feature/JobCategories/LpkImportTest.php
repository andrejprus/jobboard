<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\OccupationBranch;
use App\Models\JobCategories\OccupationTerm;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Jobs\JobListing;
use App\Models\SavedSearches\SavedSearch;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Services\JobCategories\LpkDataset;
use Database\Seeders\SystemReferencesSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class LpkImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_install_preview_replay_and_relational_depth(): void
    {
        $dataset = LpkDataset::read(['lt', 'en']);
        $import = app(ImportLpkCatalog::class);
        $before = ReferenceEntry::query()->count();
        $preview = $import->run($dataset, dryRun: true);
        $this->assertSame(3088, $preview['added']);
        $this->assertSame([], $preview['conflicts']);
        $this->assertSame($before, ReferenceEntry::query()->count());
        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, OccupationTerm::query()->count());

        $this->assertSame($preview, $import->run($dataset));
        $this->assertSame(3088, ReferenceSourceRecord::query()->where('source', LpkDataset::SOURCE)->count());
        $this->assertSame(44, Category::query()->count());
        $this->assertSame(436, OccupationBranch::query()->count());
        $this->assertSame(2608, ReferenceEntry::query()->where('kind', 'professions')->whereHas('parent.parent')->count());
        $this->assertSame(6176, OccupationTerm::query()->count());
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
        $this->assertSame('0110', $this->findCode('011001')->parent()->value('code'));
        $this->assertSame('011001', $this->findCode('011001')->sourceRecords()->value('classification_code'));
        $this->assertFalse($this->findCode('2240')->children()->exists());

        $category = $this->findCode('technology');
        $branch = $this->findCode('2512');
        $title = $this->findCode('251203');
        $choice = ['category_id' => $category->native_id, 'subcategory_id' => $branch->id, 'profession_id' => $title->id];
        $job = JobListing::factory()->published()->create(['category_id' => $choice['category_id']]);
        $job->jobFormDetails()->create(['data' => $choice]);
        $candidate = $this->seeker();
        $profile = Profile::query()->forceCreate(['user_id' => $candidate->id, 'data' => ['profession_code' => $title->code]]);
        $saved = SavedSearch::query()->forceCreate(['user_id' => $candidate->id, 'title' => 'LPK', 'filters' => $choice]);
        $title->forceFill(['active' => false, 'labels' => json_encode(['lt' => 'Programinės įrangos kūrėjas', 'en' => 'Editorial software developer'], JSON_THROW_ON_ERROR)])->save();
        $ids = ReferenceEntry::query()->whereHas('sourceRecords')->orderBy('id')->pluck('id', 'code')->all();
        for ($i = 0; $i < 2; $i++) {
            $result = $import->run($dataset);
            $this->assertSame(3088, $result['skipped']);
            $this->assertSame('Software developer', $result['manual']['en:251203']);
            $this->assertSame($ids, ReferenceEntry::query()->whereHas('sourceRecords')->orderBy('id')->pluck('id', 'code')->all());
            $this->assertFalse((bool) $title->refresh()->active);
            $this->assertSame('Editorial software developer', json_decode($title->labels, true)['en']);
            $this->assertSame($choice, $job->jobFormDetails()->firstOrFail()->data);
            $this->assertSame('251203', $profile->refresh()->data['profession_code']);
            $this->assertSame($choice, $saved->refresh()->filters);
        }
        $this->expectException(QueryException::class);
        ReferenceEntry::query()->whereKey($branch->id)->update(['parent_id' => $this->findCode('2519')->id]);
    }

    public function test_last_batch_failure_rolls_back_every_write_and_names_its_codes(): void
    {
        $dataset = LpkDataset::read(['lt', 'en']);
        $before = ReferenceEntry::query()->count();
        $failed = false;
        DB::listen(static function (QueryExecuted $query) use (&$failed): void {
            if (! $failed && in_array('031001', $query->bindings, true) && in_array('professions', $query->bindings, true)
                && in_array('Private in the armed forces', $query->bindings, true)) {
                $failed = true;
                throw new RuntimeException('Last batch');
            }
        });
        try {
            app(ImportLpkCatalog::class)->run($dataset);
            $this->fail('The last batch must fail.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('031001', $error->getMessage());
        }
        $this->assertTrue($failed);
        $this->assertSame($before, ReferenceEntry::query()->count());
        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, OccupationTerm::query()->count());
        $this->assertSame(0, ReferenceSourceRecord::query()->count());
        $this->assertSame(0, OccupationBranch::query()->count());
    }

    public function test_legacy_references_only_match_by_confirmed_keys_and_manual_translations_survive(): void
    {
        $this->seed(SystemReferencesSeeder::class);
        $legacy = $this->findCode('engineering');
        $legacy->forceFill(['labels' => json_encode(['en' => 'Edited title', 'lt' => 'Inžinerija'])])->save();
        $other = $this->findCode('software-development');
        $custom = Category::factory()->create(['slug' => 'custom-development', 'name' => 'IT, programming and data']);
        $dataset = LpkDataset::read(['lt', 'en']);
        $import = app(ImportLpkCatalog::class);
        $dryRun = $import->run($dataset, dryRun: true);
        $this->assertContains($other->code, $dryRun['unmapped']);
        $this->assertSame(9, $dryRun['updated']);
        $this->assertSame(3079, $dryRun['added']);
        $this->assertSame($dryRun, $import->run($dataset));
        $this->assertSame('Edited title', json_decode($legacy->refresh()->labels, true)['en']);
        $this->assertNotSame('Inžinerija', json_decode($legacy->labels, true)['lt']);
        $this->assertNotSame($custom->id, $this->findCode('technology')->native_id);
        $this->assertSame($other->id, $this->findCode('software-development')->id);
        $entry = $this->findCode('251203');
        $entry->forceFill(['labels' => '{"en":"Edited"}'])->save();
        $result = $import->run($dataset, missingOnly: true);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(['en' => 'Edited', 'lt' => 'Programinės įrangos kūrėjas'], json_decode($entry->refresh()->labels, true));
    }

    private function findCode(string $code): ReferenceEntry
    {
        return ReferenceEntry::query()->whereIn('kind', ['categories', 'subcategories', 'professions'])->where('code', $code)->sole();
    }
}
