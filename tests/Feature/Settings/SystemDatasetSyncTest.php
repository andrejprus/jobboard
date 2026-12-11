<?php

namespace Tests\Feature\Settings;

use App\Enums\Identity\AdminLevel;
use App\Http\Responses\ApiContract;
use App\Models\Audit\AuditLog;
use App\Models\Settings\PlatformSetting;
use Database\Seeders\SystemLanguagesSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SystemDatasetSyncTest extends TestCase
{
    use RefreshDatabase;

    private const PREVIEW = '/api/v1/admin/system-data/settings/preview';

    private const SYNC = '/api/v1/admin/system-data/settings/sync';

    private const AUDIT_ACTION = 'platform.system_dataset_synced';

    public function test_operations_require_settings_permission_and_restrict_dataset_selection(): void
    {
        $this->getJson(self::PREVIEW)->assertUnauthorized();
        $this->postJson(self::SYNC, [])->assertUnauthorized();

        foreach ([$this->seeker(), $this->admin(AdminLevel::Moderator)] as $user) {
            Sanctum::actingAs($user);
            $this->getJson(self::PREVIEW)->assertForbidden();
            $this->postJson(self::SYNC, [])->assertForbidden();
        }

        Sanctum::actingAs($this->admin());
        foreach (['languages', 'references', 'countries', 'icons', 'DemoUsersSeeder'] as $dataset) {
            $this->getJson('/api/v1/admin/system-data/'.$dataset.'/preview')->assertNotFound();
            $this->postJson('/api/v1/admin/system-data/'.$dataset.'/sync', [])->assertNotFound();
        }
        $this->assertDatabaseMissing(AuditLog::class, ['action' => self::AUDIT_ACTION]);
    }

    public function test_preview_does_not_write_and_confirmed_sync_preserves_overrides(): void
    {
        $this->seed(SystemSettingsSeeder::class);
        $owner = $this->admin();
        Sanctum::actingAs($owner);
        PlatformSetting::set('maintenance_banner', 'fixture-private-banner', $owner);
        PlatformSetting::query()->whereIn('key', ['registration_enabled', 'candidate_headline_max'])->delete();
        $missing = ['candidate_headline_max', 'registration_enabled'];

        $preview = $this->getJson(self::PREVIEW, ['Accept' => ApiContract::MEDIA_TYPE])->assertOk()
            ->assertJsonPath('data.code', 'settings')
            ->assertJsonPath('data.missing', $missing)
            ->assertJsonPath('data.inserted', [])
            ->assertDontSee('fixture-private-banner');
        $this->assertSame($preview->json('data.expected') - 2, $preview->json('data.present'));
        $this->assertDatabaseMissing(PlatformSetting::class, ['key' => 'registration_enabled']);
        $this->assertDatabaseMissing(AuditLog::class, ['action' => self::AUDIT_ACTION]);

        $revision = $preview->json('data.revision');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $revision);
        $result = $this->postJson(self::SYNC, ['revision' => $revision])->assertOk()
            ->assertJsonPath('data.missing', [])
            ->assertJsonPath('data.inserted', $missing)
            ->assertJsonPath('data.present', $preview->json('data.expected'))
            ->assertDontSee('fixture-private-banner');
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'registration_enabled', 'value' => 'true']);
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'candidate_headline_max', 'value' => '150']);
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'maintenance_banner', 'value' => '"fixture-private-banner"', 'updated_by' => $owner->id]);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $owner->id, 'action' => self::AUDIT_ACTION]);
        $audit = AuditLog::query()->where('action', self::AUDIT_ACTION)->sole();
        $this->assertSame(['dataset' => 'settings', 'inserted' => $missing], $audit->meta);

        $this->postJson(self::SYNC, ['revision' => $revision])->assertConflict();
        $this->postJson(self::SYNC, ['revision' => $result->json('data.revision')])->assertOk()
            ->assertJsonPath('data.inserted', []);
        $this->assertSame(1, AuditLog::query()->where('action', self::AUDIT_ACTION)->count());
    }

    public function test_stale_preview_and_invalid_confirmation_do_not_write(): void
    {
        $this->seed(SystemSettingsSeeder::class);
        Sanctum::actingAs($this->admin());
        PlatformSetting::query()->whereIn('key', ['registration_enabled', 'candidate_headline_max'])->delete();
        $revision = $this->getJson(self::PREVIEW)->assertOk()->json('data.revision');

        $this->postJson(self::SYNC, [])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson(self::SYNC, ['revision' => ['invalid']])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson(self::SYNC, ['revision' => str_repeat('g', 64)])->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->postJson(self::SYNC, ['revision' => $revision, 'seeder' => 'DemoUsersSeeder'])->assertUnprocessable();

        PlatformSetting::set('candidate_headline_max', 100);
        $this->postJson(self::SYNC, ['revision' => $revision], ['Accept' => ApiContract::MEDIA_TYPE])
            ->assertConflict()->assertJsonPath('error.code', 'platform_datasets.conflict');
        $this->assertDatabaseMissing(PlatformSetting::class, ['key' => 'registration_enabled']);
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'candidate_headline_max', 'value' => '100']);
        $this->assertDatabaseMissing(AuditLog::class, ['action' => self::AUDIT_ACTION]);
    }

    public function test_dataset_catalog_is_served_in_every_built_in_locale(): void
    {
        $this->seed(SystemLanguagesSeeder::class);
        $keys = ['preview', 'confirm_title', 'confirm_description', 'confirm', 'added', 'complete', 'conflict', 'invalid_request'];

        foreach (['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'] as $locale) {
            $entries = $this->getJson('/api/v1/public/translations/'.$locale.'?groups[]=platform_datasets')->assertOk()
                ->assertHeader('Content-Language', $locale)
                ->json('data.entries');

            foreach ($keys as $key) {
                $translation = 'platform_datasets.'.$key;
                $this->assertArrayHasKey($translation, $entries);
                $this->assertSame(__($translation, locale: $locale), $entries[$translation]);
                $this->assertNotSame($translation, $entries[$translation]);
            }
            $this->assertStringContainsString('{count}', $entries['platform_datasets.added']);
        }
    }
}
