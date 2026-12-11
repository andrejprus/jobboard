<?php

namespace Tests\Feature\Icons;

use App\Actions\Icons\SyncTablerIcons;
use App\Models\Icons\IconEntry;
use App\Models\Settings\PlatformSetting;
use App\Support\Icons\TablerIconCatalog;
use App\Support\Settings\PublicHeaderNavigation;
use Database\Seeders\IconRegistrySeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class TablerCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_imports_the_entire_local_registry_and_repeats_without_writing(): void
    {
        $this->artisan('icons:validate')->assertFailed();
        $this->seed(IconRegistrySeeder::class);
        $this->artisan('icons:validate')->assertSuccessful();
        $manifest = TablerIconCatalog::manifest();
        $this->assertSame(count($manifest['icons']), IconEntry::query()->where('is_active', true)->count());
        $icon = IconEntry::query()->where('code', 'tabler:bookmark-filled')->sole();
        $this->assertSame('filled', $icon->variant);
        $this->assertContains('bookmark', $icon->tags);
        $this->assertSame($manifest['version'], $icon->library_version);
        $this->assertSame(0, app(SyncTablerIcons::class)());
        $this->assertSame($icon->id, $icon->refresh()->id);
        $this->assertSame('tabler:bookmark', TablerIconCatalog::canonical('favorites'));
        $this->assertFalse(TablerIconCatalog::contains('tabler:../payload'));
        $this->assertFalse(TablerIconCatalog::contains('<svg onload="alert(1)"></svg>'));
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
}
