<?php

namespace Tests\Feature\Settings;

use App\Models\Audit\AuditLog;
use App\Models\Settings\PlatformSetting;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PublicHeaderOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_order_is_an_audited_permutation_of_registered_links(): void
    {
        $public = '/api/v1/public/settings';
        $settings = '/api/v1/admin/settings';
        $default = ['home', 'jobs', 'locations', 'companies', 'about', 'contact'];
        $order = ['jobs', 'home', 'locations', 'companies', 'about', 'contact'];
        $initial = $this->getJson($public)->assertOk()->assertJsonPath('data.public_header_order', $default)->headers->get('ETag');
        Sanctum::actingAs($this->seeker());
        $this->patchJson($settings, ['public_header_order' => $order])->assertForbidden();

        $admin = $this->admin();
        Sanctum::actingAs($admin);
        foreach ([
            ['home', 'jobs', 'jobs', 'about', 'contact'],
            ['home', 'jobs', 'companies', 'about'],
            ['home', 'jobs', 'companies', 'about', 'unregistered'],
        ] as $invalid) {
            $this->patchJson($settings, ['public_header_order' => $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors(['public_header_order']);
        }
        $this->patchJson($settings, ['public_header_order' => $order])->assertOk()
            ->assertJsonPath('data.public_header_order', $order);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $admin->id, 'action' => 'platform.settings_updated']);
        $this->assertSame($order, PlatformSetting::query()->where('key', 'public_header_order')->sole()->value);
        $this->seed(SystemSettingsSeeder::class);
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $updated = $this->getJson($public, ['If-None-Match' => $initial])->assertOk()
            ->assertJsonPath('data.public_header_order', $order)->headers->get('ETag');
        $this->assertNotNull($updated);
        $this->assertNotSame($initial, $updated);
        $this->getJson($public, ['If-None-Match' => $updated])->assertNotModified();
    }

    public function test_unrecognized_order_in_storage_uses_registered_default_links(): void
    {
        PlatformSetting::query()->insert(['key' => 'public_header_order', 'value' => '["unregistered"]']);
        $this->getJson('/api/v1/public/settings')->assertOk()
            ->assertJsonPath('data.public_header_order', ['home', 'jobs', 'locations', 'companies', 'about', 'contact']);
    }

    public function test_existing_order_survives_additions_to_the_canonical_dataset(): void
    {
        PlatformSetting::query()->insert(['key' => 'public_header_order', 'value' => '["jobs","home","old-code","contact","companies"]']);
        $this->getJson('/api/v1/public/settings')->assertOk()
            ->assertJsonPath('data.public_header_order', ['jobs', 'home', 'contact', 'companies', 'locations', 'about']);
    }

    public function test_only_optional_header_links_can_be_hidden_and_reseeding_preserves_the_override(): void
    {
        $settings = '/api/v1/admin/settings';
        $public = '/api/v1/public/settings';
        $this->getJson($public)->assertOk()->assertJsonPath('data.public_header_hidden', []);
        Sanctum::actingAs($this->seeker());
        $this->patchJson($settings, ['public_header_hidden' => ['about']])->assertForbidden();
        Sanctum::actingAs($this->admin());

        foreach ([['home'], ['jobs'], ['locations'], ['companies'], ['unknown'], ['about', 'about'], ['about' => true]] as $invalid) {
            $this->patchJson($settings, ['public_header_hidden' => $invalid])->assertUnprocessable()
                ->assertJsonValidationErrors(['public_header_hidden']);
        }

        $this->patchJson($settings, ['public_header_hidden' => ['contact', 'about']])->assertOk()
            ->assertJsonPath('data.public_header_hidden', ['about', 'contact']);
        $this->seed(SystemSettingsSeeder::class);
        $this->getJson($public)->assertOk()->assertJsonPath('data.public_header_hidden', ['about', 'contact']);
        $this->patchJson($settings, ['public_header_hidden' => []])->assertOk()->assertJsonPath('data.public_header_hidden', []);
    }
}
