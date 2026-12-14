<?php

namespace Tests\Feature\Avatars\Admin;

use App\Enums\Identity\AdminLevel;
use App\Models\Avatars\AvatarAsset;
use App\Models\Companies\Company;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\Avatars\TablerAvatarCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class AvatarMediaTest extends TestCase
{
    use RefreshDatabase;

    private const MEDIA = '/api/v1/admin/avatar-media';

    public function test_admin_permission_is_required_at_every_entry_point(): void
    {
        $this->getJson(self::MEDIA)->assertUnauthorized();
        $this->actingAs(User::factory()->employer()->create())->getJson(self::MEDIA)->assertForbidden();
        $this->actingAs(User::factory()->admin(AdminLevel::Moderator)->create());

        $this->getJson(self::MEDIA)->assertForbidden();
        $this->postJson(self::MEDIA)->assertForbidden();
        $this->getJson(self::MEDIA.'/assets/1/preview')->assertForbidden();
        $this->deleteJson(self::MEDIA.'/assets/1')->assertForbidden();
        $this->getJson(self::MEDIA.'/assignments')->assertForbidden();
        $this->putJson(self::MEDIA.'/assignments/1')->assertForbidden();
        $this->getJson(self::MEDIA.'/audit')->assertForbidden();
        $this->postJson(self::MEDIA.'/sync')->assertForbidden();
        $this->getJson(self::MEDIA.'/report')->assertForbidden();
    }

    public function test_catalog_filters_and_paginates_without_exposing_storage_paths(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin(AdminLevel::Technical)->create());
        $blue = $this->upload('Blue square.webp', 2);
        $green = $this->upload('Green square.webp', 3);
        User::factory()->create()->forceFill(['avatar_asset_id' => $blue])->save();
        AvatarAsset::query()->findOrFail($green)->forceFill(['assignable' => false])->save();

        $this->getJson(self::MEDIA.'?q=square&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.id', $blue)->assertJsonPath('data.0.assignments_count', 1)
            ->assertJsonMissingPath('data.0.path')->assertJsonMissingPath('data.0.sha256');
        $this->getJson(self::MEDIA.'?q=Green&usage=unused')
            ->assertOk()->assertJsonPath('data.0.id', $green)->assertJsonPath('data.0.assignments_count', 0);
        $this->getJson(self::MEDIA.'?usage=unused&assignable=1')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::MEDIA.'?usage=unexpected&per_page=101&page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['usage', 'per_page', 'page']);
    }

    public function test_upload_validates_image_bytes_and_rejects_duplicate_content(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());

        $this->withHeader('Accept', 'application/json')->post(self::MEDIA, [
            'image' => UploadedFile::fake()->createWithContent('invalid.webp', 'plain text'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');

        $avatar = $this->upload('Configured avatar.webp', 2);
        $this->withHeader('Accept', 'application/json')->post(self::MEDIA, [
            'image' => UploadedFile::fake()->image('Renamed avatar.webp', 2, 2),
        ])->assertConflict()->assertHeader('X-Error-Code', 'avatar_media.duplicate');

        $asset = AvatarAsset::query()->findOrFail($avatar);
        Storage::disk('local')->assertExists($asset->path);
        $this->assertSame([$asset->path], Storage::disk('local')->allFiles());
        $this->assertSame(hash_file('sha256', Storage::disk('local')->path($asset->path)), $asset->sha256);
        $this->get(self::MEDIA."/assets/{$avatar}/preview?w=96")
            ->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        Storage::disk('local')->delete($asset->path);
        $this->get(self::MEDIA."/assets/{$avatar}/preview")->assertNotFound();
    }

    public function test_only_unused_uploaded_avatars_can_be_deleted(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
        $asset = AvatarAsset::query()->findOrFail($this->upload('Photo.png', 7));
        $endpoint = self::MEDIA."/assets/{$asset->id}";
        $this->assertSame('image/webp', $asset->mime);
        $this->assertStringEndsWith('.webp', $asset->path);
        $preview = $this->get($endpoint.'/preview')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertSame(IMAGETYPE_WEBP, getimagesizefromstring($preview->streamedContent())[2]);

        $user = User::factory()->create();
        $user->avatarAsset()->associate($asset)->save();
        $this->deleteJson($endpoint)->assertConflict();
        $user->avatarAsset()->dissociate()->save();
        $asset->update(['source' => 'tabler']);
        $this->deleteJson($endpoint)->assertConflict();
        Storage::disk('local')->assertExists($asset->path);
        $asset->update(['source' => 'uploaded']);
        $this->deleteJson($endpoint)->assertNoContent();
        Storage::disk('local')->assertMissing($asset->path);
        $this->get($endpoint.'/preview')->assertNotFound();
        $this->deleteJson($endpoint)->assertNotFound();
    }

    public function test_assignments_can_be_created_replaced_and_cleared_for_regular_users(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create(['name' => 'Account owner']));
        $first = $this->upload('Series one.webp', 2);
        $second = $this->upload('Series two.webp', 3);
        $candidate = User::factory()->seeker()->create(['name' => 'Candidate user']);
        $employer = User::factory()->employer()->create(['name' => 'Employer user']);

        $this->getJson(self::MEDIA.'/assignments?status=unassigned&q=user&per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $candidate->id);
        $this->putJson(self::MEDIA."/assignments/{$candidate->id}", [])->assertUnprocessable();
        $this->putJson(self::MEDIA."/assignments/{$candidate->id}", ['avatar_asset_id' => $first])
            ->assertOk()->assertJsonPath('data.avatar.id', $first);
        $this->assertNotNull($candidate->refresh()->avatar_managed_at);
        $managedAt = $candidate->avatar_managed_at;
        $this->assertNotNull($managedAt);
        $this->travel(1)->minute();
        $this->putJson(self::MEDIA."/assignments/{$candidate->id}", ['avatar_asset_id' => $first])
            ->assertOk()->assertJsonPath('data.avatar.id', $first);
        $this->assertEquals($managedAt, $candidate->refresh()->avatar_managed_at);
        $this->putJson(self::MEDIA."/assignments/{$candidate->id}", ['avatar_asset_id' => $second])
            ->assertOk()->assertJsonPath('data.avatar.id', $second);
        $this->getJson(self::MEDIA.'/assignments?status=assigned&q=Candidate')
            ->assertOk()->assertJsonPath('data.0.avatar.id', $second);

        AvatarAsset::query()->findOrFail($first)->forceFill(['assignable' => false])->save();
        $this->putJson(self::MEDIA."/assignments/{$candidate->id}", ['avatar_asset_id' => $first])
            ->assertConflict()->assertHeader('X-Error-Code', 'avatar_media.unavailable');
        Storage::disk('local')->put(AvatarAsset::query()->findOrFail($second)->path, 'damaged');
        $this->putJson(self::MEDIA."/assignments/{$employer->id}", ['avatar_asset_id' => $second])
            ->assertConflict()->assertHeader('X-Error-Code', 'avatar_media.unavailable');
        $this->assertSame($second, $candidate->refresh()->avatar_asset_id);
        $this->getJson(self::MEDIA.'/assignments?status=assigned&q=Candidate')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id)
            ->assertJsonMissingPath('data.0.email');
        $this->getJson(self::MEDIA.'/assignments?status=unassigned&q=Employer')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $employer->id);

        $this->putJson(self::MEDIA."/assignments/{$candidate->id}", ['avatar_asset_id' => null])
            ->assertOk()->assertJsonPath('data.avatar', null);
        $this->assertNull($candidate->refresh()->avatar_asset_id);
        $this->assertNotNull($candidate->avatar_managed_at);
        $this->assertNull($employer->refresh()->avatar_asset_id);
        $this->actingAs($candidate->refresh())->get('/api/v1/auth/avatar')->assertNotFound();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonMissingPath('data.avatar_url');
    }

    public function test_audit_and_download_report_storage_integrity_and_sync_supports_preview(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
        $missing = $this->upload('Missing.webp', 2);
        $corrupt = $this->upload('Corrupt.webp', 3);
        $original = $this->upload('Original.webp', 4);
        $originalAsset = AvatarAsset::query()->findOrFail($original);
        Storage::disk('local')->delete(AvatarAsset::query()->findOrFail($missing)->path);
        Storage::disk('local')->put(AvatarAsset::query()->findOrFail($corrupt)->path, Storage::disk('local')->get($originalAsset->path));
        $this->useSyntheticCatalog();

        $this->getJson(self::MEDIA.'/audit')->assertOk()->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.missing.0.id', $missing)->assertJsonPath('data.corrupt.0.id', $corrupt)
            ->assertJsonPath('data.duplicates', [['sha256' => $originalAsset->sha256, 'ids' => [$corrupt, $original]]]);
        $this->getJson(self::MEDIA.'/report')->assertOk()->assertDownload('avatar-media-report.json')
            ->assertJsonPath('data.unassigned', 3);
        $this->postJson(self::MEDIA.'/sync', ['dry_run' => true])->assertOk()
            ->assertJsonPath('data.dry_run', true)->assertJsonPath('data.created', 1);
        $this->assertDatabaseMissing(AvatarAsset::class, ['key' => 'catalog-fixture']);
        $this->postJson(self::MEDIA.'/sync', ['dry_run' => false])->assertOk()->assertJsonPath('data.created', 1);
        $this->postJson(self::MEDIA.'/sync', ['dry_run' => false])->assertOk()->assertJsonPath('data.unchanged', 1);
        $this->postJson(self::MEDIA.'/sync')->assertUnprocessable();
    }

    public function test_assignments_are_readable_in_profile_and_chat_only_for_the_permitted_audience(): void
    {
        Storage::fake('local');
        $admin = User::factory()->admin()->create();
        $candidate = User::factory()->seeker()->create();
        $employer = User::factory()->employer()->create();
        $company = Company::factory()->for($employer, 'user')->create();
        $thread = Conversation::factory()->create([
            'employer_id' => $employer->id, 'company_id' => $company->id, 'seeker_id' => $candidate->id,
        ]);
        $this->actingAs($admin);
        $portrait = $this->upload('Portrait.webp', 7);
        foreach ([$candidate, $employer] as $account) {
            $this->putJson(self::MEDIA."/assignments/{$account->id}", ['avatar_asset_id' => $portrait])
                ->assertOk()->assertJsonPath('data.avatar.id', $portrait);
        }

        $contact = "/api/v1/auth/avatars/{$employer->id}";
        $this->actingAs(User::factory()->seeker()->create())->get($contact)->assertNotFound();
        $this->actingAs($candidate->refresh())->getJson('/api/v1/candidate/profile')
            ->assertOk()->assertJsonPath('data.profile.avatar_url', '/api/v1/candidate/profile/avatar');
        $bytes = $this->get('/api/v1/candidate/profile/avatar')->assertOk()->streamedContent();
        $this->getJson('/api/v1/candidate/messages')->assertOk()->assertJsonPath('0.contact.avatar_url', $contact);
        $this->assertSame($bytes, $this->get($contact)->assertOk()->streamedContent());

        $candidatePhoto = "/api/v1/employer/candidates/{$candidate->id}/avatar?company_id={$company->id}";
        $history = "/api/v1/employer/messages/{$thread->id}/history";
        $this->actingAs($employer->refresh())->getJson('/api/v1/employer/messages')
            ->assertOk()->assertJsonPath('0.contact.avatar_url', $candidatePhoto);
        $this->getJson($history)->assertOk()->assertJsonPath('context.contact.avatar_url', $candidatePhoto);
        $this->assertSame($bytes, $this->get($candidatePhoto)->assertOk()->streamedContent());
        $this->get("/api/v1/auth/avatars/{$candidate->id}")->assertNotFound();
        $candidate->settings()->updateOrCreate([], ['data' => ['field_visibility' => ['avatar' => 'private']]]);
        $this->getJson($history)->assertOk()->assertJsonPath('context.contact.avatar_url', null);
        $this->getJson('/api/v1/employer/messages')->assertOk()->assertJsonPath('0.contact.avatar_url', null);
        $this->get($candidatePhoto)->assertNotFound();
    }

    public function test_only_owner_can_manage_administrator_avatars(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
        $avatar = $this->upload('Staff avatar.webp', 2);
        $staff = User::factory()->admin(AdminLevel::Moderator)->create(['name' => 'Fixture admin']);
        $employer = User::factory()->employer()->create();
        $deleted = User::factory()->admin(AdminLevel::Moderator)->create([
            'name' => 'Fixture deleted admin', 'account_deleted_at' => now(),
        ]);

        $this->getJson(self::MEDIA.'/assignments?q=Fixture')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $staff->id);
        $this->putJson(self::MEDIA."/assignments/{$staff->id}", ['avatar_asset_id' => $avatar])
            ->assertOk()->assertJsonPath('data.avatar.id', $avatar);
        $this->putJson(self::MEDIA."/assignments/{$deleted->id}", ['avatar_asset_id' => $avatar])->assertNotFound();

        $this->actingAs(User::factory()->admin(AdminLevel::Technical)->create());
        $this->getJson(self::MEDIA.'/assignments?q=Fixture')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson(self::MEDIA."/assignments/{$staff->id}", ['avatar_asset_id' => null])->assertNotFound();
        $this->assertSame($avatar, $staff->refresh()->avatar_asset_id);
        $this->putJson(self::MEDIA."/assignments/{$employer->id}", ['avatar_asset_id' => $avatar])
            ->assertOk()->assertJsonPath('data.avatar.id', $avatar);
        $this->actingAs($employer->refresh())->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.avatar_url', '/api/v1/auth/avatar');
        $this->get('/api/v1/auth/avatar')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_catalog_and_assignments_keep_their_query_count_as_data_grows(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create());
        $asset = AvatarAsset::factory()->create();
        User::factory()->create(['avatar_asset_id' => $asset->id]);
        $catalog = self::MEDIA.'?per_page=50';
        $assignments = self::MEDIA.'/assignments?per_page=50';
        $this->getJson($catalog)->assertOk();
        $this->getJson($assignments)->assertOk();
        $catalogQueries = $this->listQueryCount($catalog);
        $assignmentQueries = $this->listQueryCount($assignments);

        AvatarAsset::factory()->count(45)->create()->each(
            fn (AvatarAsset $fixture) => User::factory()->create(['avatar_asset_id' => $fixture->id])
        );
        $this->assertSame($catalogQueries, $this->listQueryCount($catalog));
        $this->assertSame($assignmentQueries, $this->listQueryCount($assignments));
    }

    private function listQueryCount(string $path): int
    {
        DB::enableQueryLog();
        try {
            $this->getJson($path)->assertOk();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    private function upload(string $name, int $width): int
    {
        return $this->withHeader('Accept', 'application/json')->post(self::MEDIA, [
            'image' => UploadedFile::fake()->image($name, $width, 2),
        ])->assertCreated()->assertJsonMissingPath('data.path')->json('data.id');
    }

    private function useSyntheticCatalog(): void
    {
        $disk = Storage::disk('local');
        $image = UploadedFile::fake()->image('catalog.webp', 7, 7)->get();
        $disk->put('fixture/images/catalog.webp', $image);
        $disk->put('fixture/manifest.json', json_encode([
            'source' => 'tabler', 'version' => 'fixture', 'license' => 'MIT',
            'archive_sha256' => str_repeat('c', 64),
            'images' => [[
                'key' => 'catalog-fixture', 'file' => 'catalog.webp', 'original' => 'catalog.webp',
                'sha256' => hash('sha256', $image), 'width' => 7, 'height' => 7, 'assignable' => true,
            ]],
        ], JSON_THROW_ON_ERROR));
        $this->app->instance(TablerAvatarCatalog::class, new TablerAvatarCatalog($disk->path('fixture')));
    }
}
