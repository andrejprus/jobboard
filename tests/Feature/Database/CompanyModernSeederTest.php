<?php

namespace Tests\Feature\Database;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Enums\Companies\CompanySize;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyCertification;
use App\Models\Companies\CompanyDocument;
use App\Models\Geography\Country;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Jobs\JobListing;
use Database\Seeders\CompaniesSeeder;
use Database\Seeders\SystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

final class CompanyModernSeederTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    public function test_system_company_catalogs_are_offline_related_and_only_seed_missing_entries(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(SystemSeeder::class);

        $benefit = ReferenceEntry::query()->where(['kind' => 'benefits', 'code' => 'private-health-insurance'])->sole();
        $health = $benefit->parent()->sole();
        $this->assertSame('wellbeing', $health->code);
        $labels = json_decode($benefit->labels, true, flags: JSON_THROW_ON_ERROR);
        $this->assertEqualsCanonicalizing(['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'], array_keys($labels));
        $this->assertSame(1047, ReferenceSourceRecord::query()->where('source', 'nace-2-1')->count());
        $this->assertGreaterThan(900, ReferenceEntry::query()->whereRelation('sourceRecords', 'source', 'nace-2-1')->whereNotNull('parent_id')->count());

        $lt = Country::query()->where('code', 'LT')->sole();
        $this->getJson('/api/v1/public/references/legal_forms?locale=lt&parent_id='.$lt->id)->assertOk()
            ->assertJsonFragment(['code' => 'lt-uab', 'country_id' => $lt->id, 'name' => 'UAB · Uždaroji akcinė bendrovė']);
        $this->getJson('/api/v1/public/references/legal_forms?parent_id=9999999')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/public/references/technologies?locale=fr&q=Laravel')->assertOk()->assertJsonFragment(['name' => 'Laravel']);

        $this->postJson('/api/v1/admin/references/legal_forms', ['name' => 'Internal option', 'country_id' => $lt->id])->assertUnauthorized();
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/v1/admin/references/legal_forms', ['code' => 'lt-fixture-form', 'name' => 'Sandbox form', 'country_id' => 9999999])
            ->assertUnprocessable()->assertJsonValidationErrors('country_id');
        $this->postJson('/api/v1/admin/references/legal_forms', [
            'code' => 'lt-fixture-form', 'name' => 'Sandbox form', 'country_id' => $lt->id, 'labels' => ['lt' => 'Vietinė forma'],
        ])->assertCreated()->assertJsonPath('data.country_id', $lt->id);
        $this->postJson('/api/v1/admin/references/technologies', ['name' => 'Unlinked fixture technology'])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->patchJson('/api/v1/admin/references/benefits/'.$benefit->id, ['name' => 'Reviewed insurance', 'active' => false, 'labels' => ['lt' => 'Papildomas draudimas']])->assertOk();
        $this->seed(SystemSeeder::class);
        $this->assertDatabaseHas(ReferenceEntry::class, ['id' => $benefit->id, 'name' => 'Reviewed insurance', 'active' => false]);
        $this->assertSame('Papildomas draudimas', json_decode($benefit->refresh()->labels, true)['lt']);
        $this->assertSame(1047, ReferenceSourceRecord::query()->where('source', 'nace-2-1')->count());
    }

    public function test_large_catalog_has_real_related_data_and_preserves_edits(): void
    {
        config(['geography.dataset_path' => database_path('data/geography')]);
        Storage::fake('local');
        $this->seed([SystemSeeder::class, CompaniesSeeder::class]);

        $this->assertDatabaseCount(Company::class, 200);
        $this->assertDatabaseCount(CompanyCertification::class, 13);
        $this->assertDatabaseCount(CompanyDocument::class, 234);
        $companies = Company::query()->with('publicProfile')->get();
        $this->assertCount(200, $companies->filter(fn (Company $company) => filled($company->publicProfile->cover_url)));
        $marks = $companies->map(function (Company $company): string {
            $name = basename(parse_url($company->logo, PHP_URL_PATH));

            return hash('sha256', Storage::disk('local')->get("company-media/{$company->id}/{$name}"));
        });
        $this->assertCount(200, $marks->unique());
        $this->assertTrue($companies->every(fn (Company $company) => in_array(CompanyMediaType::Team->value, $company->publicProfile->media ?? [], true)));
        $this->assertFalse(JobListing::query()->whereDoesntHave('coverImage.asset')->exists());
        $company = Company::query()->where('slug', 'baltic-digital-systems')->sole();
        $this->assertTrue($company->user()->sole()->isEmployer());
        $profile = $company->publicProfile()->sole();
        $pictures = $company->jobs()->with('coverImage.asset')->get()->mapWithKeys(
            fn ($job) => [$job->title => $job->coverImage->asset->code]
        );
        $this->assertSame('studio-software', $pictures['Senior Laravel Developer']);
        $this->assertSame('studio-it-infrastructure', $pictures['DevOps Engineer']);
        $this->assertSame('studio-onboarding', $pictures['IT Recruiter']);
        $this->assertSame('studio-customer-service', $pictures['Customer Support Specialist']);
        $this->assertSame(185, $profile->employee_count);
        $this->assertSame(CompanySize::Medium, $profile->sizeGroup());
        $this->assertSame(3, $company->offices()->count());
        $this->assertSame(10, $company->departments()->count());
        $this->assertSame(10, $company->catalogSelections()->where('kind', 'benefits')->count());
        $this->assertCount(8, array_keys($profile->media, CompanyMediaType::Office->value, true));
        $this->assertCount(5, array_keys($profile->media, CompanyMediaType::Workplace->value, true));
        $this->assertCount(3, array_keys($profile->media, CompanyMediaType::Team->value, true));
        $this->assertCount(16, $profile->media_metadata);
        $this->assertSame(7, $company->jobs()->available()->count());
        $this->assertSame(1, $company->applications()->count());
        $this->assertSame(1, $company->interviews()->count());
        $credential = $company->certifications()->sole();
        $this->assertSame('unverified', $credential->verification_status->value);
        $this->assertStringContainsString('evidence exercise', $credential->title);
        foreach (CompanyDocument::query()->cursor() as $document) {
            $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($document->path));
        }
        $sample = $company->documents()->where('type', CompanyDocumentType::Presentation)->sole();
        $this->assertSame(CompanyDocumentVisibility::Public, $sample->visibility);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($sample->path));
        $logo = basename(parse_url($company->logo, PHP_URL_PATH));
        $this->assertStringStartsWith('RIFF', Storage::disk('local')->get("company-media/{$company->id}/{$logo}"));
        $headquarters = $company->offices()->where('is_headquarters', true)->sole();
        $headquarters->update(['name' => 'Edited headquarters']);
        $logoUrl = $company->logo;
        $company->update(['description' => 'Editor supplied a description']);
        $this->seed(CompaniesSeeder::class);

        $this->assertDatabaseCount(Company::class, 200);
        $this->assertSame('Editor supplied a description', $company->refresh()->description);
        $this->assertSame($logoUrl, $company->logo);
        $this->assertSame('Edited headquarters', $headquarters->refresh()->name);
        $this->assertSame(3, $company->offices()->count());
    }

    public function test_company_factory_states_link_real_records(): void
    {
        Storage::fake('local');
        $company = Company::factory()->fullyPopulated()->verified()->create();
        $this->assertNotNull($company->verified_at);
        $this->assertSame(3, $company->offices()->count());
        $this->assertSame(3, $company->jobs()->available()->count());
        $this->assertSame(2, $company->catalogSelections()->count());
        $this->assertSame(3, $company->departments()->count());
        $this->assertSame(2, $company->members()->count());
        $document = $company->documents()->sole();
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($document->path));

        $remote = Company::factory()->remoteFirst()->withoutJobs()->create();
        $this->assertSame(['remote'], $remote->publicProfile()->sole()->work_modes);
        $this->assertSame(0, $remote->jobs()->count());

        $international = Company::factory()->international()->create();
        $this->assertCount(2, $international->offices()->pluck('country_id')->unique());
    }

    public function test_company_catalog_is_disabled_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('db:seed', ['--class' => CompaniesSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertDatabaseCount(Company::class, 0);
    }
}
