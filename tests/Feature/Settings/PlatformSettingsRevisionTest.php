<?php

namespace Tests\Feature\Settings;

use App\Models\Audit\AuditLog;
use App\Models\Settings\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PlatformSettingsRevisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_stale_settings_editor_cannot_overwrite_a_newer_change(): void
    {
        $settings = '/api/v1/admin/settings';
        Sanctum::actingAs($this->admin());
        $first = $this->getJson($settings)->assertOk()->json('data.revision');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $first);
        $second = $this->patchJson($settings, ['revision' => $first, 'candidate_headline_max' => 100])
            ->assertOk()->json('data.revision');
        $this->assertNotSame($first, $second);

        Sanctum::actingAs($this->admin());
        $this->patchJson($settings, ['revision' => $first, 'candidate_headline_max' => 120, 'ui_home_companies' => false])
            ->assertConflict();
        $this->assertSame(100, PlatformSetting::get('candidate_headline_max'));
        $this->assertTrue(PlatformSetting::get('ui_home_companies'));
        $this->assertDatabaseCount(AuditLog::class, 1);
        $this->patchJson($settings, ['revision' => $second, 'ui_home_companies' => false])
            ->assertOk()->assertJsonPath('data.candidate_headline_max', 100)
            ->assertJsonPath('data.ui_home_companies', false);
    }
}
