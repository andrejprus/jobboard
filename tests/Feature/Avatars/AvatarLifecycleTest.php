<?php

namespace Tests\Feature\Avatars;

use App\Actions\Avatars\AssignInitialAvatars;
use App\Actions\CandidateProfiles\ManageProfileAvatar;
use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Enums\Identity\AdminLevel;
use App\Models\Avatars\AvatarAsset;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Queries\Avatars\AvatarCoverage;
use App\Services\Avatars\TablerAvatarCatalog;
use Database\Seeders\TablerAvatarsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class AvatarLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const MEDIA = '/api/v1/admin/avatar-media';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_official_pack_is_reproducible_across_chunks_for_every_cabinet_and_admin_level(): void
    {
        $manifest = json_decode(file_get_contents(database_path('data/media/avatars/tabler/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        $expected = collect($manifest['images'])->where('assignable', true)->sortBy('key')->pluck('key')->values();
        $this->assertSame('2.0.0', $manifest['version']);
        $this->assertCount(510, $manifest['images']);
        $this->assertLessThan(510, $expected->count());
        $this->assertGreaterThan(100, $expected->count());

        $real = User::factory()->create();
        $removed = User::factory()->create(['avatar_managed_at' => now()]);
        $deleted = User::factory()->create(['account_deleted_at' => now()]);
        $accounts = collect(AdminLevel::cases())->map(static fn (AdminLevel $level) => User::factory()->admin($level)->create());
        $accounts->push(User::factory()->employer()->create());
        $accounts = $accounts->concat(User::factory()->seeker()->count(101)->create());
        $selected = User::query()->whereKey([...$accounts->pluck('id'), $removed->id, $deleted->id]);
        $assign = app(AssignInitialAvatars::class);
        $this->seed(TablerAvatarsSeeder::class);
        $this->assertSame($accounts->count(), $assign($selected));
        $this->assertDatabaseCount(AvatarAsset::class, 510);
        $actual = fn () => User::query()->whereKey($accounts->pluck('id'))->orderBy('id')->with('avatarAsset')
            ->get()->map(static fn (User $user) => $user->avatarAsset?->key)->all();
        $this->assertSame($expected->take($accounts->count())->all(), $actual());
        $this->seed(TablerAvatarsSeeder::class);
        $this->assertSame(0, $assign($selected));
        $this->assertSame($expected->take($accounts->count())->all(), $actual());
        foreach ([$real, $removed, $deleted] as $untouched) {
            $this->assertNull($untouched->refresh()->avatar_asset_id);
        }
        $coverage = app(AvatarCoverage::class)->measure();
        $this->assertSame($accounts->count(), $coverage['covered']);
        $this->assertSame($accounts->count() + 2, $coverage['users']);
        $this->assertSame(2, $coverage['without_avatar']);
        $this->assertSame($accounts->count(), $coverage['unique_catalog_avatars']);
        $this->assertSame(101, $coverage['by_cabinet']['candidate']['covered']);
        $this->assertSame(1, $coverage['by_cabinet']['employer']['covered']);
        $this->assertSame(count(AdminLevel::cases()), $coverage['by_cabinet']['admin']['covered']);
        foreach (['avatars:validate', 'avatars:statistics', 'avatars:coverage', 'avatars:duplicates', 'avatars:missing', 'media:audit'] as $command) {
            $this->artisan($command)->assertSuccessful();
        }

        $asset = $accounts->first()->refresh()->avatarAsset;
        foreach ([24, 32, 40, 48, 64, 80, 96, 128, 160, 192, 256, 320] as $width) {
            $response = $this->actingAs($accounts->first())->get('/api/v1/auth/avatar?w='.$width)
                ->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
            $bytes = $response->streamedContent();
            $this->assertSame([$width, $width, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($bytes), 0, 3));
            $this->assertNotFalse(imagecreatefromstring($bytes));
        }
        $this->getJson('/api/v1/auth/avatar?w=81')->assertUnprocessable();
        $disk = Storage::disk('local');
        $variants = $disk->allFiles('avatars/variants/'.$asset->sha256);
        $this->assertCount(12, $variants);
        $this->assertSame($bytes, $this->get('/api/v1/auth/avatar?w=320')->assertOk()->streamedContent());
        $this->assertSame($variants, $disk->allFiles('avatars/variants/'.$asset->sha256));
        $this->assertSame($asset->sha256, hash('sha256', $this->get('/api/v1/auth/avatar')->assertOk()->streamedContent()));
    }

    public function test_review_withdrawal_updates_existing_assets_even_when_bytes_match_and_preserves_manual_decisions(): void
    {
        $catalog = app(TablerAvatarCatalog::class);
        $catalog->import();
        $excluded = AvatarAsset::query()->where('assignable', false)->firstOrFail();
        $excluded->update(['assignable' => true]);
        $auto = User::factory()->create(['avatar_asset_id' => $excluded->id]);
        $manual = User::factory()->create(['avatar_asset_id' => $excluded->id, 'avatar_managed_at' => now()]);
        $real = User::factory()->create(['avatar_asset_id' => $excluded->id]);
        $this->assertSame(1, $catalog->import(true)['repaired']);
        $this->assertTrue($excluded->refresh()->assignable);
        $this->assertSame(1, $catalog->import()['repaired']);
        $this->assertFalse($excluded->refresh()->assignable);
        $this->assertSame(1, app(AssignInitialAvatars::class)(User::query()->whereKey([$auto->id, $manual->id])));
        $this->assertTrue($auto->refresh()->avatarAsset->assignable);
        $this->assertSame($excluded->id, $manual->refresh()->avatar_asset_id);
        $this->assertSame($excluded->id, $real->refresh()->avatar_asset_id);
        $this->actingAs($manual)->get('/api/v1/auth/avatar?w=32')->assertNotFound();
        $this->actingAs(User::factory()->admin()->create())->get(self::MEDIA."/assets/{$excluded->id}/preview?w=32")->assertOk();
    }

    public function test_personal_profile_photo_is_never_an_admin_assignment_or_a_catalog_variant(): void
    {
        $owner = User::factory()->seeker()->create(['name' => 'Private portrait']);
        $portrait = AvatarAsset::factory()->create();
        $owner->avatarAsset()->associate($portrait)->save();
        $upload = '/api/v1/candidate/profile/avatar';
        $this->actingAs($owner)->postJson($upload, ['avatar' => UploadedFile::fake()->image('photo.png', 600, 600)])
            ->assertOk()->assertJsonPath('data.profile.avatar_url', $upload);
        $this->assertNull($owner->refresh()->avatar_asset_id);
        $this->assertNotNull($owner->avatar_managed_at);
        $this->actingAs($owner)->get('/api/v1/auth/avatar?w=40')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame([], Storage::disk('local')->allFiles('avatars/variants'));
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(self::MEDIA.'/assignments?q=Private%20portrait')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson(self::MEDIA.'/assignments/'.$owner->id, ['avatar_asset_id' => $portrait->id])->assertNotFound();
        $this->assertNull($owner->refresh()->avatar_asset_id);
        $this->actingAs($owner)->deleteJson($upload)->assertOk()->assertJsonMissingPath('data.profile.avatar_url');
        $this->assertSame([], Storage::disk('local')->allFiles('career-avatars'));
        $this->actingAs($owner)->get('/api/v1/auth/avatar?w=40')->assertNotFound();
    }

    public function test_other_career_assets_cannot_be_served_or_removed_through_avatar_paths(): void
    {
        $owner = User::factory()->create();
        $path = 'career-certificates/document.png';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('document.png')->get());
        Profile::factory()->for($owner)->create(['data' => ['avatar_path' => $path, 'avatar_mime' => 'image/png']]);
        $this->actingAs($owner)->get('/api/v1/auth/avatar?w=40')->assertNotFound();
        app(ManageProfileAvatar::class)->remove($owner);
        Storage::disk('local')->assertExists($path);
    }

    public function test_a_saved_personal_portrait_cannot_be_silently_displaced_by_a_catalog_write(): void
    {
        $person = User::factory()->seeker()->create(['name' => 'Original portrait']);
        $url = 'https://photos.example.test/profile.webp';
        $profile = Profile::factory()->for($person)->create(['data' => ['avatar' => $url]]);
        $portrait = AvatarAsset::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson(self::MEDIA.'/assignments?q=Original%20portrait')->assertOk()->assertJsonCount(0, 'data');
        foreach ([$portrait->id, null] as $choice) {
            $this->putJson(self::MEDIA.'/assignments/'.$person->id, ['avatar_asset_id' => $choice])->assertNotFound();
        }
        $this->assertSame($url, $profile->refresh()->data['avatar']);
        $this->assertNull($person->refresh()->avatar_asset_id);
    }

    public function test_damaged_source_is_unavailable_even_after_a_variant_was_cached_and_deletion_clears_variants(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $image = UploadedFile::fake()->image('sample.png', 128, 128);
        $id = $this->withHeader('Accept', 'application/json')->post(self::MEDIA, ['image' => $image])->assertCreated()->json('data.id');
        $asset = AvatarAsset::query()->findOrFail($id);
        $disk = Storage::disk('local');
        $endpoint = self::MEDIA."/assets/{$id}";
        $url = $endpoint.'/preview?w=32';
        $original = $this->get($url)->assertOk()->streamedContent();
        $variants = $disk->allFiles('avatars/variants');
        $this->assertCount(1, $variants);
        $disk->put($variants[0], 'invalid');
        $this->assertSame($original, $this->get($url)->assertOk()->streamedContent());
        $disk->put($asset->path, 'corrupted');
        $this->get($url)->assertNotFound();
        $this->get($endpoint.'/preview')->assertNotFound();
        $this->deleteJson($endpoint)->assertNoContent();
        $this->assertSame([], $disk->allFiles('avatars/variants'));
    }

    public function test_fixture_checksums_follow_an_explicit_stable_key(): void
    {
        $fixture = AvatarAsset::factory()->create(['key' => 'manual-portrait']);
        $this->assertTrue($fixture->matchesChecksum());
    }

    public function test_an_inactive_team_membership_cannot_expose_an_already_rendered_contact_photo(): void
    {
        $owner = User::factory()->employer()->create();
        $team = Company::factory()->for($owner, 'user')->create();
        $member = User::factory()->employer()->create(['avatar_asset_id' => AvatarAsset::factory()]);
        $membership = CompanyMember::factory()->for($team)->for($member)->create(['membership_status' => CompanyMembershipStatus::Active]);
        $url = "/api/v1/auth/avatars/{$member->id}?w=24";
        $this->actingAs(User::factory()->employer()->create())->get($url)->assertNotFound();
        $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        foreach ([CompanyMembershipStatus::Suspended, CompanyMembershipStatus::Invited, CompanyMembershipStatus::Removed] as $status) {
            $membership->forceFill(['membership_status' => $status, 'active' => true])->save();
            $this->get($url)->assertNotFound();
        }
    }

    public function test_incorrect_catalog_metadata_is_reported_and_cannot_be_served_or_assigned(): void
    {
        $asset = AvatarAsset::factory()->create(['mime' => 'image/jpeg']);
        $target = User::factory()->create();
        $this->actingAs(User::factory()->admin()->create());
        $this->get(self::MEDIA."/assets/{$asset->id}/preview")->assertNotFound();
        $this->putJson(self::MEDIA.'/assignments/'.$target->id, ['avatar_asset_id' => $asset->id])->assertConflict();
        $this->getJson(self::MEDIA.'/audit')->assertOk()->assertJsonPath('data.corrupt.0.id', $asset->id);
        $this->artisan('avatars:validate')->assertFailed();
        $asset->update(['mime' => 'image/png', 'height' => 999]);
        $this->get(self::MEDIA."/assets/{$asset->id}/preview?w=24")->assertNotFound();
    }
}
