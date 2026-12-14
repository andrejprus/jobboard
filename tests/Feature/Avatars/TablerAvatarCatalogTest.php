<?php

namespace Tests\Feature\Avatars;

use App\Enums\Identity\DeviceTokenAbility;
use App\Models\Applications\Application;
use App\Models\Avatars\AvatarAsset;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use App\Services\Avatars\TablerAvatarCatalog;
use Database\Seeders\TablerAvatarsSeeder;
use Database\Seeders\UserAvatarsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class TablerAvatarCatalogTest extends TestCase
{
    use RefreshDatabase;

    private string $collection;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->collection = storage_path('framework/testing/avatar-fixtures/'.fake()->uuid());
        File::ensureDirectoryExists($this->collection.'/images');
        $this->app->instance(TablerAvatarCatalog::class, new TablerAvatarCatalog($this->collection));
    }

    protected function tearDown(): void
    {
        if (isset($this->collection)) {
            File::deleteDirectory($this->collection);
        }

        parent::tearDown();
    }

    public function test_catalog_and_assignment_repeat_preserving_portraits_and_manual_decisions(): void
    {
        $this->fixture();
        $selected = User::factory()->seeker()->createMany([
            ['email' => 'candidate-1@jobboard.test'],
            ['email' => 'candidate-2@jobboard.test'],
            ['email' => 'candidate-3@jobboard.test'],
        ]);
        $real = User::factory()->create();
        $manual = User::factory()->employer()->create(['email' => 'owner-1@jobboard.test', 'avatar_managed_at' => now()]);
        $photograph = User::factory()->create(['email' => 'candidate-4@jobboard.test']);
        Profile::factory()->for($photograph)->create(['data' => ['avatar_path' => 'career-avatars/chosen.png', 'avatar_mime' => 'image/png']]);

        $this->artisan('avatars:sync', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseCount(new AvatarAsset, 0);
        $this->seed([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);

        $assigned = $selected->map(fn (User $user) => $user->refresh()->avatar_asset_id)->all();
        $this->assertNotNull($assigned[0]);
        $this->assertNotNull($assigned[1]);
        $this->assertNotSame($assigned[0], $assigned[1]);
        $this->assertSame($assigned[0], $assigned[2]);
        $this->assertNull($real->refresh()->avatar_asset_id);
        $this->assertNull($manual->refresh()->avatar_asset_id);
        $this->assertNull($photograph->refresh()->avatar_asset_id);

        $this->seed([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);

        $this->assertDatabaseCount(new AvatarAsset, 3);
        $this->assertSame($assigned, $selected->map(fn (User $user) => $user->refresh()->avatar_asset_id)->all());
        $asset = $selected->first()->avatarAsset()->firstOrFail();
        Storage::disk('local')->assertExists($asset->path);
        $this->actingAs($selected->first())->get('/api/v1/auth/avatar?w=24')
            ->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->artisan('avatars:validate')->assertSuccessful();
        $this->artisan('avatars:coverage')->assertSuccessful();
        $this->artisan('media:audit')->assertSuccessful();
    }

    public function test_production_seeders_do_not_assign_to_local_fixture_addresses(): void
    {
        $this->fixture();
        $candidate = User::factory()->create(['email' => 'candidate-1@jobboard.test']);
        $this->app->detectEnvironment(static fn () => 'production');

        $this->seed([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);

        $this->assertNull($candidate->fresh()->avatar_asset_id);
        $this->assertDatabaseCount(new AvatarAsset, 0);
    }

    public function test_invalid_checksum_refuses_the_whole_pack_before_import(): void
    {
        $this->fixture();
        File::put($this->collection.'/images/test-3.webp', 'invalid');

        $this->artisan('avatars:import', ['--source' => 'tabler'])->assertFailed();
        $this->assertDatabaseCount(new AvatarAsset, 0);
    }

    public function test_candidate_settings_hide_a_catalog_avatar_and_the_direct_image_url(): void
    {
        $this->fixture();
        $candidate = User::factory()->seeker()->create(['email' => 'candidate-1@jobboard.test']);
        $setting = UserSetting::factory()->for($candidate)->create(['data' => ['profile_audience' => 'public']]);
        $this->seed([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);
        $url = "/api/v1/public/candidates/{$candidate->id}/avatar";

        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $setting->update(['data' => ['profile_audience' => 'public', 'field_visibility' => ['avatar' => 'private']]]);
        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->seeker()->create())->get("/api/v1/auth/avatars/{$candidate->id}")->assertNotFound();
        $this->actingAs($candidate)->get('/api/v1/auth/avatar?w=160')->assertOk();
    }

    public function test_device_client_reads_the_same_private_avatar_as_the_web_client(): void
    {
        $this->fixture();
        $employer = User::factory()->employer()->create(['email' => 'owner-1@jobboard.test']);
        $this->seed([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);
        $token = $employer->createToken('avatar-test', [DeviceTokenAbility::AccountRead->value])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.avatar_url', '/api/v1/auth/avatar');
        $this->withToken($token)->get('/api/v1/auth/avatar?w=48')->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_candidate_card_and_application_use_the_same_asset_under_separate_privacy_routes(): void
    {
        $this->fixture();
        $candidate = User::factory()->seeker()->create(['email' => 'candidate-1@jobboard.test']);
        $settings = UserSetting::factory()->for($candidate)->create(['data' => ['profile_audience' => 'public']]);
        $employer = User::factory()->employer()->create(['email' => 'owner-1@jobboard.test']);
        $team = Company::factory()->for($employer, 'user')->create();
        $vacancy = JobListing::factory()->for($team)->create();
        Application::factory()->for($candidate)->for($vacancy, 'job')->create();
        $this->seed([TablerAvatarsSeeder::class, UserAvatarsSeeder::class]);

        $public = "/api/v1/public/candidates/{$candidate->id}";
        $employerRoute = "/api/v1/employer/candidates/{$candidate->id}/avatar?company_id={$team->id}";
        $this->getJson($public)->assertOk()->assertJsonPath('data.profile.avatar_url', $public.'/avatar');
        $publicBytes = $this->get($public.'/avatar')->assertOk()->streamedContent();

        $this->actingAs($employer)->getJson("/api/v1/employer/applications?company_id={$team->id}")
            ->assertOk()->assertJsonPath('data.0.candidate.avatar_url', $employerRoute);
        $this->assertSame($publicBytes, $this->get($employerRoute)->assertOk()->streamedContent());

        $settings->update(['data' => ['profile_audience' => 'public', 'field_visibility' => ['avatar' => 'private']]]);
        $this->getJson("/api/v1/employer/applications?company_id={$team->id}")
            ->assertOk()->assertJsonMissingPath('data.0.candidate.avatar_url');
        $this->get($employerRoute)->assertNotFound();
    }

    private function fixture(): void
    {
        $images = [];
        foreach ([10, 20, 30] as $index => $color) {
            $key = 'test-'.($index + 1);
            $file = $key.'.webp';
            $path = $this->collection.'/images/'.$file;
            $image = imagecreatetruecolor(32, 32);
            imagefill($image, 0, 0, imagecolorallocate($image, $color, $color + 20, $color + 40));
            imagewebp($image, $path, 100);
            $images[] = [
                'key' => $key, 'file' => $file, 'original' => $file,
                'sha256' => hash_file('sha256', $path), 'width' => 32, 'height' => 32, 'assignable' => $index < 2,
            ];
        }
        File::put($this->collection.'/manifest.json', json_encode([
            'source' => 'tabler', 'version' => 'fixture', 'source_url' => 'https://tabler.io/avatars',
            'archive_url' => 'https://r.tabler.io/buy-avatars', 'archive_sha256' => str_repeat('a', 64),
            'license' => 'fixture', 'images' => $images,
        ], JSON_THROW_ON_ERROR));
    }
}
