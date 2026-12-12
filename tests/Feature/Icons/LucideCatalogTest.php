<?php

namespace Tests\Feature\Icons;

use App\Actions\Icons\SyncLucideIcons;
use App\Models\Icons\IconEntry;
use App\Models\Settings\PlatformSetting;
use App\Support\Icons\LucideIconCatalog;
use App\Support\Settings\PublicHeaderNavigation;
use Database\Seeders\IconRegistrySeeder;
use Database\Seeders\SystemLanguagesSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LucideCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_imports_the_entire_local_registry_and_repeats_without_writing(): void
    {
        $this->artisan('icons:validate')->assertFailed();
        $this->seed(IconRegistrySeeder::class);
        $this->artisan('icons:validate')->assertSuccessful();
        $manifest = LucideIconCatalog::manifest();
        $this->assertSame(count($manifest['icons']), IconEntry::query()->where('is_active', true)->count());
        $icon = IconEntry::query()->where('code', 'lucide:bookmark-filled')->sole();
        $this->assertSame('filled', $icon->variant);
        $this->assertContains('bookmark', $icon->tags);
        $this->assertSame($manifest['version'], $icon->library_version);
        $this->assertSame(0, app(SyncLucideIcons::class)());
        $this->assertSame($icon->id, $icon->refresh()->id);
        $this->assertSame('lucide:bookmark', LucideIconCatalog::canonical('favorites'));
        $this->assertFalse(LucideIconCatalog::contains('tabler:../payload'));
        $this->assertFalse(LucideIconCatalog::contains('<svg onload="alert(1)"></svg>'));
    }

    public function test_header_and_brand_choices_require_permission_and_registered_codes(): void
    {
        $admin = '/api/v1/admin/settings';
        $public = '/api/v1/public/settings';
        $defaults = PublicHeaderNavigation::icons();
        $custom = [...$defaults, 'home' => 'tabler:home-filled'];
        Sanctum::actingAs($this->seeker());
        $this->patchJson($admin, ['public_header_icons' => $custom])->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->patchJson($admin, ['public_header_icons' => [...$custom, 'jobs' => 'tabler:../invalid'],
            'ui_brand_icon' => 'tabler:unavailable-example'])->assertUnprocessable()
            ->assertJsonValidationErrors(['public_header_icons', 'ui_brand_icon']);
        $this->patchJson($admin, ['public_header_icons' => ['home' => 'tabler:home'], 'ui_brand_icon' => 'tabler:home'])
            ->assertUnprocessable()->assertJsonValidationErrors('public_header_icons');
        $this->patchJson($admin, ['public_header_icons' => $custom, 'ui_brand_icon' => 'tabler:acorn'])->assertOk();
        $this->seed(SystemSettingsSeeder::class);
        $this->assertSame($custom, PlatformSetting::get('public_header_icons'));
        $this->getJson($public)->assertOk()->assertJsonPath('data.public_header_icons', $custom)
            ->assertJsonPath('data.ui_brand_icon', 'tabler:acorn');
        $this->patchJson($admin, ['public_header_icons' => $defaults, 'ui_brand_icon' => 'jobs'])->assertOk();
        $this->getJson($public)->assertJsonPath('data.public_header_icons', $defaults)->assertJsonPath('data.ui_brand_icon', 'jobs');
    }

    public function test_catalog_audits_detect_missing_stale_and_extra_records_and_respect_manual_deactivation(): void
    {
        $this->artisan('icons:sync')->assertSuccessful();
        $this->artisan('icons:coverage', ['--json' => true])->expectsOutputToContain('"directions":65')->assertSuccessful();
        $this->artisan('icons:duplicates', ['--json' => true])->expectsOutput('{"duplicates":[]}')->assertSuccessful();
        $this->artisan('icons:translations', ['--json' => true])->expectsOutput('{"locales":12,"translation_gaps":[]}')->assertSuccessful();
        $this->artisan('icons:missing', ['--json' => true])->expectsOutput('{"missing":[],"registry_issues":[]}')->assertSuccessful();
        $this->artisan('icons:report', ['--json' => true])->expectsOutputToContain('"names_per_locale":2184')->assertSuccessful();
        $this->assertSame('lucide:chart-no-axes-combined', LucideIconCatalog::manifest()['directions']['consulting']);
        $this->assertSame('lucide:building-complex', LucideIconCatalog::manifest()['directions']['public-administration']);
        $this->assertSame('lucide:shield-exclamation-point', LucideIconCatalog::manifest()['directions']['security-emergency']);
        $this->assertSame('lucide:nut', IconEntry::query()->available()->matching('tabler:acorn food')->sole()->code);
        $this->assertSame('lucide:star-filled', IconEntry::query()->available()->matching('star favorite filled')->sole()->code);

        $icon = IconEntry::query()->where('code', 'lucide:star')->sole();
        $icon->update(['is_active' => false, 'sort_order' => 17]);
        $this->artisan('icons:validate')->assertSuccessful();
        $this->assertFalse(IconEntry::query()->available()->whereKey($icon)->exists());
        $icon->update(['library_version' => '0.0.0', 'aliases' => ['tabler:acorn']]);
        $this->artisan('icons:duplicates', ['--json' => true])->expectsOutputToContain('tabler:acorn')->assertFailed();
        $this->artisan('icons:validate')->expectsOutputToContain('lucide:star.library_version')->assertFailed();
        $extra = $icon->replicate()->fill(['code' => 'lucide:no-longer-in-library', 'icon_name' => 'NoLongerInLibrary', 'is_active' => true]);
        $extra->save();
        IconEntry::query()->where('code', 'lucide:bookmark')->delete();
        $this->artisan('icons:missing', ['--json' => true])->expectsOutputToContain('lucide:bookmark')->assertFailed();
        $this->artisan('icons:sync')->assertSuccessful();
        $this->assertFalse($icon->refresh()->is_active);
        $this->assertSame(17, $icon->sort_order);
        $this->assertFalse($extra->refresh()->is_active);
        $this->artisan('icons:validate')->assertSuccessful();
    }

    public function test_icon_names_are_requested_separately_and_published_with_the_translation_manager(): void
    {
        $this->seed([SystemLanguagesSeeder::class, IconRegistrySeeder::class]);
        $group = '/api/v1/public/translations/lt?groups[]=icon_names';
        $this->getJson('/api/v1/public/translations/lt?groups[]=icons')->assertOk()
            ->assertJsonMissingPath('data.disabled_icons')->assertJsonMissing(['icon_names.heart' => 'Širdis']);
        $original = $this->getJson($group)->assertOk()->assertJsonCount(2184, 'data.entries')
            ->assertJsonFragment(['icon_names.heart' => 'Širdis'])->assertJsonPath('data.disabled_icons', []);
        IconEntry::query()->where('code', 'lucide:star')->update(['is_active' => false]);
        Once::flush();
        $this->getJson($group, ['If-None-Match' => $original->headers->get('ETag')])->assertOk()
            ->assertJsonPath('data.disabled_icons', ['lucide:star']);

        $workspace = '/api/v1/admin/translation-workspace';
        $this->actingAs($this->admin());
        $input = ['locale' => 'lt', 'key' => 'icon_names.heart'];
        $this->putJson($workspace.'/drafts', $input + ['text' => 'Širdelė', 'expected_revision' => 0])->assertOk();
        $this->getJson($group)->assertJsonFragment(['icon_names.heart' => 'Širdis']);
        foreach (['review', 'approve', 'publish'] as $step => $operation) {
            $this->postJson($workspace.'/'.$operation, $input + ['expected_revision' => $step + 1])->assertOk();
        }
        $this->getJson($group)->assertOk()->assertJsonFragment(['icon_names.heart' => 'Širdelė']);
        $this->getJson('/api/v1/public/translations/en?groups[]=icon_names')->assertOk()->assertJsonFragment(['icon_names.heart' => 'Heart']);
    }

    public function test_registry_upgrade_can_be_rolled_back_without_removing_the_existing_preferences(): void
    {
        $migration = require database_path('migrations/2026_12_28_000013_upgrade_lucide_icons.php');
        $entry = new IconEntry;
        $migration->down();
        $this->assertFalse(Schema::hasColumn($entry->getTable(), 'label_key'));
        $old = IconEntry::query()->create([
            'code' => 'tabler:star', 'library' => 'tabler', 'icon_name' => 'IconStar', 'variant' => 'outline',
            'category' => 'shape', 'tags' => ['favorite'], 'label' => 'Star', 'description' => 'Five points',
            'aliases' => [], 'is_active' => false, 'sort_order' => 17, 'library_version' => '3.0.0',
        ]);
        $migration->up();
        $this->assertTrue(Schema::hasColumn($entry->getTable(), 'description_key'));
        $this->assertFalse($old->refresh()->is_active);
        $this->assertSame(17, $old->sort_order);
        $migration->down();
        $this->assertSame('tabler:star', $old->refresh()->code);
        $migration->up();
    }

    public function test_all_historical_codes_resolve_and_sync_preserves_both_old_and_current_settings(): void
    {
        $aliases = json_decode(file_get_contents(database_path('data/icons/legacy-aliases.json')), true, flags: JSON_THROW_ON_ERROR);
        $historical = [];
        foreach ($aliases as $slug => $names) {
            foreach ($names as $name) {
                $historical['tabler:'.$name] = 'lucide:'.$slug;
            }
        }
        $this->assertCount(6934, $historical);
        $this->assertSame($historical, array_map(LucideIconCatalog::canonical(...), array_combine(array_keys($historical), array_keys($historical))));
        $legacy = IconEntry::query()->create([
            'code' => 'tabler:acorn', 'library' => 'tabler', 'icon_name' => 'IconAcorn', 'variant' => 'outline',
            'category' => 'nature', 'tags' => ['acorn'], 'label' => 'Acorn', 'description' => 'Custom legacy entry',
            'aliases' => [], 'is_active' => false, 'sort_order' => 17, 'library_version' => '3.0.0',
        ]);
        $this->seed(IconRegistrySeeder::class);
        $modern = IconEntry::query()->where('code', 'lucide:star')->sole();
        $modern->update(['is_active' => false, 'sort_order' => 19]);
        $this->artisan('icons:sync')->assertSuccessful();
        $this->assertFalse($legacy->refresh()->is_active);
        $this->assertSame('Custom legacy entry', $legacy->description);
        $this->assertSame(17, $legacy->sort_order);
        $this->assertSame(19, $modern->refresh()->sort_order);
        $this->assertSame(['lucide:star', 'tabler:acorn'], LucideIconCatalog::disabledCodes());
        $this->assertTrue(LucideIconCatalog::selectable('lucide:nut'));
        $this->assertFalse(LucideIconCatalog::selectable('tabler:acorn'));
        $this->assertFalse(LucideIconCatalog::selectable('tabler:star'));
        $this->assertFalse(LucideIconCatalog::selectable('lucide:star'));
        $this->assertTrue(LucideIconCatalog::selectable('tabler:star', 'tabler:star'));
        $this->assertFalse(LucideIconCatalog::selectable('lucide:invalid-code', 'lucide:invalid-code'));
    }

    public function test_an_inactive_brand_override_remains_visible_and_cannot_be_chosen_again_after_replacement(): void
    {
        $this->seed(IconRegistrySeeder::class);
        Sanctum::actingAs($this->admin());
        $admin = '/api/v1/admin/settings';
        $this->patchJson($admin, ['ui_brand_icon' => 'tabler:star'])->assertOk();
        IconEntry::query()->where('code', 'lucide:star')->update(['is_active' => false]);
        Once::flush();
        $this->getJson('/api/v1/public/settings')->assertJsonPath('data.ui_brand_icon', 'tabler:star');
        $this->patchJson($admin, ['ui_brand_icon' => 'tabler:star'])->assertOk();
        $this->patchJson($admin, ['ui_brand_icon' => 'lucide:zoom-in'])->assertOk();
        $this->patchJson($admin, ['ui_brand_icon' => 'tabler:star'])->assertUnprocessable()->assertJsonValidationErrors('ui_brand_icon');
        $this->patchJson($admin, ['ui_brand_icon' => 'lucide:star'])->assertUnprocessable()->assertJsonValidationErrors('ui_brand_icon');
        $this->getJson('/api/v1/public/settings')->assertJsonPath('data.ui_brand_icon', 'lucide:zoom-in');
    }
}
