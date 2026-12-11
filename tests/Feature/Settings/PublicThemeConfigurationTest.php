<?php

namespace Tests\Feature\Settings;

use App\Support\Settings\Theme\ThemePalette;
use Database\Seeders\PlatformThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PublicThemeConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_configuration_returns_only_active_tokens_and_changes_its_etag_at_publication(): void
    {
        $this->seed(PlatformThemeSeeder::class);
        $path = '/api/v1/config/theme';
        $settings = '/api/v1/admin/themes';
        $defaults = ThemePalette::resolve()->tokens();
        $initialTypography = ['page_heading' => 100, 'section_heading' => 100, 'card_heading' => 100, 'body_text' => 100];
        $initial = $this->getJson($path)->assertOk()
            ->assertExactJson(['data' => ['tokens' => $defaults, 'typography' => $initialTypography]]);
        $etag = $initial->headers->get('ETag');
        $this->assertNotNull($etag);
        $this->getJson($path, ['If-None-Match' => $etag])->assertNotModified();

        Sanctum::actingAs($this->admin());
        $revision = $this->getJson($settings)->assertOk()->json('data.revision');
        $tokens = $defaults;
        $typography = [...$initialTypography, 'card_heading' => 110, 'body_text' => 125];
        $draft = $this->patchJson($settings, compact('revision', 'tokens', 'typography'))->assertOk()->json('data.revision');
        $this->getJson($path, ['If-None-Match' => $etag])->assertNotModified();
        $this->postJson($settings.'/publish', ['revision' => $draft])->assertOk();
        $this->getJson($path, ['If-None-Match' => $etag])->assertOk()->assertExactJson(['data' => compact('tokens', 'typography')]);
    }
}
