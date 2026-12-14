<?php

namespace Tests\Feature\Database;

use App\Actions\Companies\ManageCompanyMedia;
use App\Actions\Media\ManagePublicImage;
use App\Enums\Companies\CompanyMediaType;
use App\Enums\Identity\AdminLevel;
use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Localization\ManagedLocale;
use App\Models\Media\MediaAsset;
use App\Models\Messaging\MessageAttachment;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Queries\Media\MediaAudit;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\Companies\CompanyMedia;
use App\Support\Media\StudioMedia;
use Database\Seeders\DevelopmentImagesSeeder;
use Database\Seeders\DevelopmentMediaSeeder;
use Database\Seeders\HiringScenarioSeeder;
use Database\Seeders\SystemImagesSeeder;
use Database\Seeders\SystemLanguagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DevelopmentMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_development_files_are_real_private_where_expected_and_repeatable(): void
    {
        $disk = Storage::fake('local');
        $owner = User::factory()->employer()->create(['email' => 'owner-1@jobboard.test']);
        $company = Company::factory()->for($owner)->create(['slug' => 'media', 'logo' => null]);
        $candidate = User::factory()->seeker()->create(['email' => 'candidate-1@jobboard.test']);
        $real = User::factory()->seeker()->create();

        $this->seed(DevelopmentMediaSeeder::class);
        $profile = $company->refresh()->publicProfile;
        $assets = CompanyMedia::assets($company, $profile);
        self::assertCount(4, $assets);
        foreach ($assets as $asset) {
            $disk->assertExists(CompanyMedia::path($company->id, $asset['id']));
            $response = $this->get($asset['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
            self::assertNotFalse(getimagesizefromstring($response->streamedContent()));
        }
        self::assertCount(2, array_filter($assets, fn (array $asset) => $asset['type'] === CompanyMediaType::Office->value));

        $resume = Resume::query()->where('user_id', $candidate->id)->sole();
        $versions = $resume->versions()->get();
        self::assertSame(['pdf', 'docx'], $versions->map(fn ($version) => $version->format->value)->all());
        self::assertStringStartsWith('%PDF-', $disk->get($versions[0]->path));
        self::assertNotNull(ValidResumeFile::docxText($disk->path($versions[1]->path)));
        $disk->assertExists($versions[1]->path);
        $url = '/api/v1/candidate/resumes/'.$resume->id.'/versions/'.$versions[0]->id;
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($real)->getJson($url)->assertNotFound();
        $this->actingAs($candidate)->get($url.'?preview=1')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        self::assertFalse(Resume::query()->where('user_id', $real->id)->exists());
        self::assertSame(2, ProfileEntry::query()->where('user_id', $candidate->id)->count());
        foreach (ProfileEntry::query()->where('user_id', $candidate->id)->get() as $entry) {
            $disk->assertExists($entry->data['document_path'] ?? $entry->data['attachment_files'][0]['path']);
        }

        $paths = $disk->allFiles();
        $this->seed(DevelopmentMediaSeeder::class);
        self::assertSame($paths, $disk->allFiles());
        self::assertSame($assets, CompanyMedia::assets($company->refresh(), $profile->refresh()));
        self::assertSame(2, $resume->versions()->count());
    }

    public function test_seeder_preserves_a_company_photo_and_skips_production(): void
    {
        Storage::fake('local');
        $owner = User::factory()->employer()->create(['email' => 'owner-1@jobboard.test']);
        $company = Company::factory()->for($owner)->create(['logo' => 'https://example.test/owner-logo.webp']);
        $candidate = User::factory()->seeker()->create(['email' => 'candidate-1@jobboard.test']);

        $this->app->detectEnvironment(fn () => 'production');
        $this->seed(DevelopmentMediaSeeder::class);
        self::assertSame([], Storage::disk('local')->allFiles());
        self::assertFalse(Resume::query()->where('user_id', $candidate->id)->exists());

        $this->app->detectEnvironment(fn () => 'testing');
        $this->seed(DevelopmentMediaSeeder::class);
        self::assertSame('https://example.test/owner-logo.webp', $company->refresh()->logo);
    }

    public function test_images_seed_restores_legacy_fixtures_without_creating_documents_or_touching_other_accounts(): void
    {
        $disk = Storage::fake('local');
        $owner = User::factory()->employer()->create(['name' => 'Test Employer', ...config('identity.development_sign_in.employer')]);
        $company = Company::factory()->for($owner)->create(['slug' => 'tech-corp', 'logo' => null]);
        $job = JobListing::factory()->for($company)->published()->create();
        $otherEmployer = User::factory()->employer()->create();
        $otherCompany = Company::factory()->for($otherEmployer)->create(['logo' => null]);
        $candidate = User::factory()->seeker()->create(['name' => 'Test Seeker', ...config('identity.development_sign_in.candidate')]);
        $photo = UploadedFile::fake()->image('photo.png', 96, 96)->storeAs('career-avatars', 'keep.png', 'local');
        Profile::factory()->for($candidate)->create(['data' => ['avatar_path' => $photo, 'avatar_mime' => 'image/png']]);

        $this->app->detectEnvironment(static fn () => 'production');
        $this->artisan('db:seed', ['--class' => DevelopmentImagesSeeder::class, '--force' => true])->assertSuccessful();
        self::assertNull($owner->refresh()->avatar_asset_id);
        self::assertNull($company->refresh()->logo);

        $this->app->detectEnvironment(static fn () => 'testing');
        $this->seed(DevelopmentImagesSeeder::class);

        self::assertTrue($owner->refresh()->isEmployer());
        self::assertNotNull($owner->avatar_asset_id);
        self::assertTrue($candidate->refresh()->isSeeker());
        self::assertNull($candidate->avatar_asset_id);
        self::assertTrue($otherEmployer->refresh()->isEmployer());
        self::assertNull($otherEmployer->avatar_asset_id);
        self::assertNull($otherCompany->refresh()->logo);
        self::assertSame(0, Resume::query()->count());
        self::assertSame(0, ProfileEntry::query()->count());
        self::assertSame(1, $job->coverImage()->count());

        $response = $this->getJson('/api/v1/public/companies/tech-corp')->assertOk();
        foreach ([$response->json('data.logo'), $response->json('data.profile.cover_url'), ...$response->json('data.profile.office_photos')] as $url) {
            $image = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
            self::assertNotFalse(getimagesizefromstring($image->streamedContent()));
        }
        $this->actingAs($owner)->get('/api/v1/auth/avatar?w=48')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->actingAs($candidate)->get('/api/v1/auth/avatar')->assertOk()->assertHeader('Content-Type', 'image/png');

        $files = $disk->allFiles();
        $this->seed(DevelopmentImagesSeeder::class);
        self::assertSame($files, $disk->allFiles());
    }

    public function test_seeded_featured_image_does_not_replace_a_logo_saved_after_the_company_was_loaded(): void
    {
        $disk = Storage::fake('local');
        $owner = User::factory()->employer()->create();
        $company = Company::factory()->for($owner)->create(['logo' => null]);
        $images = app(ManageCompanyMedia::class);
        $posted = $images->upload($company, $owner, CompanyMediaType::Logo, UploadedFile::fake()->image('saved.png'));

        $images->upload($company, $owner, CompanyMediaType::Logo, UploadedFile::fake()->image('default.png'), preserveFeatured: true);

        self::assertSame($posted['url'], $company->refresh()->logo);
        self::assertSame([CompanyMedia::path($company->id, $posted['id'])], $disk->allFiles());
    }

    public function test_hiring_scenario_stores_private_working_documents_and_can_be_repeated(): void
    {
        $local = Storage::fake('local');
        $public = Storage::fake('public');
        $this->seed(HiringScenarioSeeder::class);
        $application = Application::query()->sole();
        $owner = User::query()->where('email', 'hiring-employer@jobboard.test')->sole();
        $company = $owner->company;
        $document = $company->verificationDocuments()->sole();
        foreach ([$application->resumeVersion->path, $document->path] as $path) {
            self::assertTrue(ValidResumeFile::isValidPdfFile($local->path($path)));
            $public->assertMissing($path);
        }
        self::assertNull($company->verified_at);
        self::assertEqualsCanonicalizing(['application/pdf', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'image/webp'],
            MessageAttachment::query()->pluck('mime')->all());

        $endpoint = '/api/v1/employer/companies/'.$company->id.'/verification-documents';
        $this->actingAs(User::factory()->employer()->create())->getJson($endpoint)->assertForbidden();
        $this->actingAs($owner)->getJson($endpoint)->assertOk()->assertJsonPath('data.0.name', 'verification-sample.pdf')
            ->assertJsonMissingPath('data.0.path');

        $paths = $local->allFiles();
        $this->seed(HiringScenarioSeeder::class);
        self::assertSame($paths, $local->allFiles());
        self::assertSame(1, $company->verificationDocuments()->count());
    }

    public function test_public_library_serves_real_images_and_limits_admin_assignment(): void
    {
        Storage::fake('local');
        $category = Category::factory()->create(['slug' => 'engineering']);
        $job = JobListing::factory()->for($category)->published()->create();
        $city = $this->geographicCity($this->geographicRegion('LT', 'LT-VL', 'Vilnius county'), 'Vilnius');
        $this->seed(SystemLanguagesSeeder::class);
        $this->seed(SystemImagesSeeder::class);
        $this->seed(SystemImagesSeeder::class);
        self::assertSame(count(StudioMedia::entries()), MediaAsset::count());
        self::assertSame(1, $category->coverImage()->count());
        $node = $this->getJson('/api/v1/public/job-discovery/categories')->assertOk()->json('data.children.0.image');
        self::assertTrue($node['synthetic']);
        $response = $this->get($node['url'].'?w=128')->assertOk()->assertHeader('Content-Type', 'image/webp');
        self::assertSame(128, getimagesizefromstring($response->streamedContent())[0]);

        $this->getJson('/api/v1/public/job-discovery/cities/'.$city->id, ['Accept-Language' => 'lt'])
            ->assertOk()->assertJsonPath('data.hierarchy.2.image.synthetic', false)
            ->assertJsonPath('data.hierarchy.2.image.alt', 'Vilniaus panorama nuo Gedimino pilies bokšto')
            ->assertJsonPath('data.hierarchy.2.image.credit.name', 'Hans Brian Brandsberg Berg');

        $url = '/api/v1/admin/avatar-media/images';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->employer()->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->admin(AdminLevel::Technical)->create());
        $upload = fn () => UploadedFile::fake()->image('briefing.png', 280, 180);
        $new = $this->post($url, ['image' => $upload()])->assertCreated()
            ->assertJsonPath('data.image.width', 280)->assertJsonMissingPath('data.path')->json('data.id');
        $this->post($url, ['image' => $upload()])->assertSuccessful()->assertJsonPath('data.id', $new);
        $this->patchJson($url.'/'.$new, ['name' => 'Briefing', 'locale' => 'en', 'alt_text' => 'Meeting room'])
            ->assertOk()->assertJsonPath('data.alt_text.en', 'Meeting room');
        $this->patchJson($url.'/'.$new, ['name' => 'Briefing', 'locale' => 'lt', 'alt_text' => 'Susitikimų kambarys'])
            ->assertOk()->assertJsonPath('data.alt_text.lt', 'Susitikimų kambarys')->assertJsonPath('data.alt_text.en', 'Meeting room');
        $this->patchJson($url.'/'.$new, ['name' => 'Briefing', 'locale' => 'xx', 'alt_text' => null])->assertUnprocessable();
        $this->putJson($url.'/'.$new.'/placement', ['kind' => 'job', 'target_id' => $job->id])->assertOk()->assertJsonPath('data.usage', 1);
        $this->deleteJson($url.'/'.$new)->assertConflict();
        $this->getJson('/api/v1/public/jobs/'.$job->slug)->assertOk()->assertJsonPath('data.cover_image.synthetic', false)
            ->assertJsonPath('data.cover_image.alt', 'Meeting room');
        $realScene = MediaAsset::query()->where('code', 'studio-vilnius')->firstOrFail();
        $this->putJson($url.'/'.$realScene->id.'/placement', ['kind' => 'city', 'target_id' => $city->id])->assertOk()
            ->assertJsonPath('data.usage', 1);
    }

    public function test_category_images_are_localized_repairable_and_keep_manual_placements_and_captions(): void
    {
        Storage::fake('local');
        $this->seed(SystemLanguagesSeeder::class);
        $languages = ManagedLocale::query()->where('active', true)->pluck('code')->all();
        $support = Category::factory()->create(['slug' => 'customer-service']);
        $marketing = Category::factory()->create(['slug' => 'marketing']);
        $this->seed(SystemImagesSeeder::class);
        $this->assertSame('studio-customer-service', $support->coverImage?->asset?->code);
        $this->assertSame('studio-marketing', $marketing->coverImage?->asset?->code);
        $this->assertSame([], app(MediaAudit::class)->inspect()['translation_gaps']);
        $this->assertGreaterThanOrEqual(106, MediaAsset::query()->where('synthetic', true)->count());
        foreach (MediaAsset::query()->get() as $asset) {
            $this->assertSame([], array_diff($languages, array_keys($asset->alt_text ?? [])), $asset->code);
            $this->assertSame($asset->sha256, hash_file('sha256', Storage::disk('local')->path($asset->path)));
        }
        $original = $support->coverImage->asset;
        $alternative = $marketing->coverImage->asset;
        $images = app(ManagePublicImage::class);
        $images->assign($alternative, 'category', $support->id);
        $images->updateMetadata($alternative, 'New title', 'lt', 'Rinkodaros skyrius');
        $images->updateMetadata($alternative, 'New title', 'de', null);
        Storage::disk('local')->put($original->path, 'damaged');
        Storage::disk('local')->delete($alternative->path);
        $this->seed(SystemImagesSeeder::class);
        $this->assertSame($alternative->id, $support->refresh()->coverImage->asset->id);
        $this->assertSame('Rinkodaros skyrius', $alternative->refresh()->alt_text['lt']);
        $this->assertArrayNotHasKey('de', $alternative->alt_text);
        $this->assertSame('New title', $alternative->name);
        $this->assertSame([['id' => $alternative->id, 'locales' => ['de']]], app(MediaAudit::class)->inspect()['translation_gaps']);
        foreach ([$original, $alternative] as $restored) {
            $this->assertSame($restored->sha256, hash_file('sha256', Storage::disk('local')->path($restored->path)));
        }
    }

    public function test_media_schema_upgrade_preserves_existing_images_and_attribution(): void
    {
        Storage::fake('local');
        $this->seed(SystemImagesSeeder::class);
        $image = MediaAsset::query()->where('code', 'studio-software')->sole();
        $table = $image->getTable();
        Schema::table($table, fn ($schema) => $schema->dropColumn(['license_url', 'source_url', 'attribution']));

        $migration = require database_path('migrations/2026_12_26_000130_complete_media_asset_attribution.php');
        $migration->up();
        $migration->up();
        $image->refresh()->update(['attribution' => 'Preserved credit']);
        $migration->down();

        self::assertSame('Preserved credit', $image->refresh()->attribution);
        self::assertSame(count(StudioMedia::entries()), MediaAsset::query()->count());
        $imageUrl = route('audience.public.media.image', ['fingerprint' => $image->sha256], false);
        $this->get($imageUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_public_images_use_a_separate_budget_and_do_not_start_a_session(): void
    {
        Storage::fake('local');
        $this->seed(SystemImagesSeeder::class);
        config(['api.rate_limits.anonymous_per_minute' => 1, 'api.rate_limits.public_media_per_minute' => 2]);

        $this->getJson('/api/v1/public/languages')->assertOk();
        $this->getJson('/api/v1/public/languages')->assertTooManyRequests();

        $path = route('audience.public.media.image', ['fingerprint' => MediaAsset::query()->where('code', 'studio-software')->value('sha256')], false);
        $headers = ['Referer' => 'http://localhost/'];
        $this->get($path, $headers)->assertOk()->assertHeaderMissing('Set-Cookie')->assertHeader('X-RateLimit-Limit', '2');
        $this->get($path.'?w=128', $headers)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($path, $headers)->assertTooManyRequests()->assertHeader('Retry-After');
    }
}
