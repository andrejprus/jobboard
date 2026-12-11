<?php

namespace Tests\Feature\Settings;

use App\Models\Localization\ManagedLocale;
use App\Models\Settings\PlatformSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LocaleDateFormatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_date_formats_for_active_locales_and_public_settings_expose_them(): void
    {
        $locales = ManagedLocale::query()->where('active', true)->orderBy('code')->pluck('code')->all();
        $this->assertNotEmpty($locales);
        $settingsUrl = '/api/v1/admin/settings';
        Sanctum::actingAs($this->admin());
        $initial = $this->getJson($settingsUrl)->assertOk()->json('data');
        $formats = $initial['date_formats'];
        $formats['lt'] = 'year_month_day_dash';
        $formats[$locales[0]] = 'day_month_year_dot';

        $this->patchJson($settingsUrl, ['revision' => $initial['revision'], 'date_formats' => $formats])
            ->assertOk()->assertJsonPath('data.date_formats.lt', 'year_month_day_dash');
        $this->assertSame('year_month_day_dash', PlatformSetting::get('date_formats')['lt']);
        $this->getJson('/api/v1/public/settings')
            ->assertOk()->assertJsonPath('data.date_formats.lt', 'year_month_day_dash');
    }

    public function test_admin_date_formats_reject_inactive_locales_and_unknown_formats(): void
    {
        $url = '/api/v1/admin/settings';
        Sanctum::actingAs($this->admin());
        $initial = $this->getJson($url)->assertOk()->json('data');
        $formats = $initial['date_formats'];
        $formats['inactive-locale'] = 'day_month_year_dot';

        $this->patchJson($url, ['revision' => $initial['revision'], 'date_formats' => $formats])
            ->assertUnprocessable()->assertJsonValidationErrors('date_formats');

        unset($formats['inactive-locale']);
        $formats[array_key_first($formats)] = 'arbitrary-pattern';
        $revision = $this->getJson($url)->assertOk()->json('data.revision');
        $this->patchJson($url, ['revision' => $revision, 'date_formats' => $formats])
            ->assertUnprocessable()->assertJsonValidationErrors('date_formats');
    }
}
