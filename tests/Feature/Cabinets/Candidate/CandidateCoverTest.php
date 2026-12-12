<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Queries\Media\MediaAudit;
use Database\Seeders\DevelopmentMediaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateCoverTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate/profile/cover';

    public function test_private_upload_replacement_variants_and_removal_share_the_profile_photo_privacy_rules(): void
    {
        $media = Storage::fake('local');
        $owner = $this->seeker();
        $employer = $this->employer();
        $public = '/api/v1/public/candidates/'.$owner->id;
        $company = '/api/v1/employer/candidates/'.$owner->id;
        Sanctum::actingAs($owner);
        $this->postJson(self::API, ['cover' => UploadedFile::fake()->create('bad.png', 1, 'image/png')])
            ->assertUnprocessable()->assertJsonValidationErrors(['cover']);
        $this->postJson(self::API, ['cover' => UploadedFile::fake()->image('desk.jpg', 1280, 480)])
            ->assertOk()->assertJsonPath('data.profile.cover_url', self::API)->assertJsonMissingPath('data.profile.cover_file');
        $previous = $owner->careerProfile()->sole()->data['cover_file'];
        $media->assertExists($previous['path']);
        $audit = app(MediaAudit::class);
        $this->assertSame(1, $audit->inspect()['relationships']['profile_covers']);
        $publicDisk = Storage::fake('public');
        $publicDisk->put($previous['path'], $media->get($previous['path']));
        $this->assertSame('profile_cover', $audit->inspect()['non_private'][0]['type']);
        $publicDisk->delete($previous['path']);
        $this->assertSame('image/webp', $previous['mime']);
        $this->assertSame($previous['sha256'], hash('sha256', $media->get($previous['path'])));
        $variant = $this->get(self::API.'?w=320')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertSame([320, 120], array_slice(getimagesizefromstring($variant->streamedContent()), 0, 2));
        $this->assertStringContainsString('no-store', $variant->headers->get('Cache-Control'));
        $this->patchJson('/api/v1/candidate/privacy', ['profile_audience' => 'public'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson($public)->assertOk()->assertJsonPath('data.profile.cover_url', $public.'/cover');
        $this->get($public.'/cover?w=480')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        Sanctum::actingAs($employer);
        $this->get($company.'/cover')->assertOk();
        $this->deleteJson(self::API)->assertForbidden();
        Sanctum::actingAs($owner);
        $this->postJson(self::API, ['cover' => UploadedFile::fake()->image('office.png', 800, 360)])->assertOk();
        $media->assertMissing($previous['path']);
        $new = $owner->careerProfile()->sole()->data['cover_file'];
        $this->patchJson('/api/v1/candidate/privacy', ['field_visibility' => ['avatar' => 'private']])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson($public)->assertOk()->assertJsonMissingPath('data.profile.cover_url');
        $this->get($public.'/cover?w=480')->assertNotFound();
        Sanctum::actingAs($employer);
        $this->get($company.'/cover')->assertNotFound();
        Sanctum::actingAs($owner);
        $this->deleteJson(self::API)->assertOk()->assertJsonMissingPath('data.profile.cover_url');
        $media->assertMissing($new['path']);
        $this->get(self::API)->assertNotFound();
    }

    public function test_removing_a_demo_cover_does_not_remove_the_shared_file_or_restore_it_on_the_next_run(): void
    {
        $media = Storage::fake('local');
        $owner = $this->seeker();
        $owner->forceFill(['is_demo' => true])->save();
        $other = $this->seeker();
        $this->seed(DevelopmentMediaSeeder::class);
        $cover = $owner->careerProfile()->sole()->coverImage()->with('asset')->sole();
        $media->assertExists($cover->asset->path);
        Sanctum::actingAs($other);
        $this->get(self::API)->assertNotFound();
        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/candidate/profile')->assertOk()->assertJsonPath('data.profile.cover_url', self::API);
        $this->get(self::API)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->deleteJson(self::API)->assertOk();
        $this->seed(DevelopmentMediaSeeder::class);
        $this->get(self::API)->assertNotFound();
        $media->assertExists($cover->asset->path);
        $this->assertFalse($owner->careerProfile()->sole()->coverImage()->exists());
    }
}
