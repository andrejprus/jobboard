<?php

namespace Tests\Feature\Database;

use App\Models\Icons\IconEntry;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Localization\ManagedLocale;
use App\Models\Settings\JobDetailSection;
use App\Models\Settings\PlatformSetting;
use App\Models\Settings\ThemePublication;
use Database\Seeders\SystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

final class SystemDatasetStatusTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    public function test_dataset_status_requires_platform_settings_permission(): void
    {
        $this->getJson('/api/v1/admin/system-data')->assertUnauthorized();
        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/v1/admin/system-data')->assertForbidden();
    }

    public function test_administrator_can_find_missing_seed_records_without_exposing_setting_values(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(SystemSeeder::class);
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        PlatformSetting::set('maintenance_banner', 'seed-status-private-fixture', $admin);
        PlatformSetting::query()->where('key', 'ui_home_companies')->delete();
        ManagedLocale::query()->where('code', 'it')->delete();
        ManagedLocale::query()->where('code', 'lt')->update(['active' => false]);
        ReferenceEntry::query()->where(['kind' => 'categories', 'code' => 'product'])->delete();
        IconEntry::query()->where('code', 'lucide:nut')->delete();
        ThemePublication::query()->delete();
        JobDetailSection::query()->whereKey(JobDetailSection::PAGE)->delete();

        $response = $this->getJson('/api/v1/admin/system-data')->assertOk()
            ->assertJsonPath('data.complete', false)
            ->assertJsonPath('data.datasets.0.missing', ['ui_home_companies'])
            ->assertJsonPath('data.datasets.1.missing', ['it'])
            ->assertJsonPath('data.datasets.2.missing', ['categories:product'])
            ->assertJsonPath('data.datasets.3.missing', [])
            ->assertJsonPath('data.datasets.4.code', 'icons')
            ->assertJsonPath('data.datasets.4.missing', ['lucide:nut'])
            ->assertJsonPath('data.datasets.5.version', null)
            ->assertJsonPath('data.datasets.5.code', 'themes')
            ->assertJsonPath('data.datasets.5.missing', ['light'])
            ->assertJsonPath('data.datasets.6.version', null)
            ->assertJsonPath('data.datasets.6.code', 'job-detail-sections')
            ->assertJsonPath('data.datasets.6.present', 0)
            ->assertJsonPath('data.datasets.6.missing.0', 'benefits')
            ->assertDontSee('seed-status-private-fixture');
        $settings = $response->json('data.datasets.0');
        $this->assertSame($settings['expected'] - 1, $settings['present']);

        $this->artisan('jobboard:seeders:coverage', ['--json' => true])->assertFailed();
        $this->artisan('jobboard:seeders:sync', ['--dry-run' => true])->assertSuccessful();
        $this->assertDatabaseMissing(PlatformSetting::class, ['key' => 'ui_home_companies']);
        $this->assertDatabaseMissing(ManagedLocale::class, ['code' => 'it']);

        $this->seed(SystemSeeder::class);

        $this->getJson('/api/v1/admin/system-data')->assertOk()
            ->assertJsonPath('data.complete', true)
            ->assertJsonPath('data.datasets.0.missing', [])
            ->assertJsonPath('data.datasets.1.missing', [])
            ->assertJsonPath('data.datasets.2.missing', [])
            ->assertJsonPath('data.datasets.4.missing', [])
            ->assertJsonPath('data.datasets.5.missing', [])
            ->assertJsonPath('data.datasets.6.missing', []);
        $this->artisan('jobboard:seeders:coverage', ['--json' => true])->assertSuccessful();
        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'lt', 'active' => false]);

        IconEntry::query()->delete();
        $this->getJson('/api/v1/admin/system-data')->assertOk()
            ->assertJsonPath('data.complete', false)
            ->assertJsonPath('data.datasets.4.present', 0)
            ->assertJsonCount(30, 'data.datasets.4.missing');
    }
}
