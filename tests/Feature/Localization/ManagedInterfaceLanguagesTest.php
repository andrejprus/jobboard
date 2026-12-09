<?php

namespace Tests\Feature\Localization;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ManagedInterfaceLanguagesTest extends TestCase
{
    use RefreshDatabase;

    private const LOCALES = ['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'];

    public function test_all_shipped_locales_are_visible_with_native_names(): void
    {
        $response = $this->getJson('/api/v1/public/languages')->assertOk()->assertHeader('Content-Language', 'en');

        $languages = collect($response->json('data'))->keyBy('code');
        $this->assertSame(self::LOCALES, $languages->keys()->sort()->values()->all());
        $this->assertSame('Deutsch', $languages['de']['name']);
        $this->assertSame('Lietuvių', $languages['lt']['name']);
        $this->assertSame('Українська', $languages['uk']['name']);
        $this->assertSame(['en'], $languages->where('is_default', true)->keys()->all());
    }

    public function test_negotiation_uses_active_codes_and_preserves_a_custom_region(): void
    {
        $actor = $this->admin();
        $this->actingAs($actor)->putJson('/api/v1/admin/languages/fr-CA', [
            'name' => 'Français canadien',
            'active' => true,
        ])->assertOk();
        $this->putJson('/api/v1/admin/languages/fr', ['name' => 'Français', 'active' => false])->assertOk();
        $this->putJson('/api/v1/admin/languages/et', [
            'name' => 'Eesti',
            'active' => true,
            'is_default' => true,
        ])->assertOk();

        $this->getJson('/api/v1/public/languages', ['Accept-Language' => 'fr-CA,en;q=0.8'])
            ->assertOk()->assertHeader('Content-Language', 'fr-CA');
        $this->getJson('/api/v1/public/languages', ['Accept-Language' => 'zz'])
            ->assertOk()->assertHeader('Content-Language', 'et');
        $this->getJson('/api/v1/public/languages', ['Accept-Language' => 'zz,en;q=0'])
            ->assertOk()->assertHeader('Content-Language', 'et');
        $this->putJson('/api/v1/admin/languages/fr-CA', ['name' => 'Français canadien', 'active' => false])->assertOk();
        $this->getJson('/api/v1/public/languages', ['Accept-Language' => 'fr,de;q=0.8'])
            ->assertOk()->assertHeader('Content-Language', 'de');
        $this->getJson('/api/v1/public/translations/fr')->assertNotFound();
    }

    public function test_active_public_translations_return_imported_entries_and_requested_locale(): void
    {
        $this->actingAs($this->admin())->putJson('/api/v1/admin/translations/uk', [
            'entries' => ['navigation.jobs' => 'Відкриті вакансії'],
        ])->assertOk();

        $this->getJson('/api/v1/public/translations/uk', ['Accept-Language' => 'en'])
            ->assertOk()->assertHeader('Content-Language', 'uk')
            ->assertJsonPath('data.locale', 'uk')
            ->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.entries', ['navigation.jobs' => 'Відкриті вакансії']);
    }

    public function test_admin_validation_override_merges_with_file_messages_and_does_not_leak(): void
    {
        $request = ['Accept-Language' => 'lt'];
        $integerMessage = $this->getJson('/api/v1/countries?per_page=netinkama', $request)->assertUnprocessable()
            ->json('errors.per_page.0');
        $rangeMessage = $this->getJson('/api/v1/countries?per_page=51', $request)->assertUnprocessable()
            ->json('errors.per_page.0');

        $this->actingAs($this->admin())->putJson('/api/v1/admin/translations/lt', [
            'entries' => ['validation.between.numeric' => 'Tinkinta :attribute reikšmė nuo :min iki :max.'],
        ])->assertOk();

        $this->getJson('/api/v1/countries?per_page=51', $request)->assertUnprocessable()
            ->assertHeader('Content-Language', 'lt')
            ->assertJsonPath('errors.per_page.0', 'Tinkinta puslapio dydis reikšmė nuo 1 iki 50.');
        $this->getJson('/api/v1/countries?per_page=netinkama', $request)->assertUnprocessable()
            ->assertJsonPath('errors.per_page.0', $integerMessage);
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => []])->assertOk();

        $this->getJson('/api/v1/countries?per_page=51', $request)->assertUnprocessable()
            ->assertJsonPath('errors.per_page.0', $rangeMessage);
    }

    public function test_validation_errors_use_the_negotiated_language_for_each_shipped_locale(): void
    {
        foreach (self::LOCALES as $locale) {
            $expected = __('validation.between.numeric', [
                'attribute' => __('validation.attributes.per_page', [], $locale),
                'min' => 1,
                'max' => 50,
            ], $locale);
            $this->getJson('/api/v1/countries?per_page=51', ['Accept-Language' => $locale])
                ->assertUnprocessable()
                ->assertHeader('Content-Language', $locale)
                ->assertHeader('Vary', 'Accept-Language')
                ->assertJsonPath('errors.per_page.0', $expected);
        }
    }

    public function test_registry_upgrade_preserves_admin_name_activation_and_default(): void
    {
        DB::table('managed_languages')->where('code', 'en')->update(['is_default' => false]);
        DB::table('managed_languages')->where('code', 'pl')->update([
            'name' => 'Polski (JobBoard)',
            'active' => true,
            'is_default' => true,
        ]);
        DB::table('managed_languages')->where('code', 'lv')->update(['active' => false]);
        DB::table('managed_languages')->where('code', 'de')->delete();

        $migration = require database_path('migrations/2026_12_22_000100_register_supported_interface_languages.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('managed_languages', ['code' => 'de', 'name' => 'Deutsch', 'active' => true, 'is_default' => false]);
        $this->assertDatabaseHas('managed_languages', ['code' => 'pl', 'name' => 'Polski (JobBoard)', 'active' => true, 'is_default' => true]);
        $this->assertDatabaseHas('managed_languages', ['code' => 'lv', 'active' => false]);
        $this->assertSame(['pl'], DB::table('managed_languages')->where('is_default', true)->pluck('code')->all());
    }

    public function test_admin_coverage_recognizes_installed_validation_catalogs(): void
    {
        $response = $this->actingAs($this->admin())->getJson('/api/v1/admin/languages')->assertOk();
        $languages = collect($response->json('data'))->keyBy('code');

        $this->assertArrayHasKey('lt', $languages->all());
        $this->assertNotContains('validation.required', $languages['lt']['missing']);
        $this->assertGreaterThan(0, $languages['lt']['translation_percent']);
    }
}
