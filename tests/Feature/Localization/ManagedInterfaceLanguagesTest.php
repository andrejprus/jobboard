<?php

namespace Tests\Feature\Localization;

use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslationVersion;
use App\Services\Localization\ManagedLanguage;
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

    public function test_public_catalog_pages_keep_the_default_first_and_exclude_disabled_languages(): void
    {
        $extra = array_map(fn (int $number) => [
            'code' => 'zz'.chr(97 + intdiv($number, 26)).'-'.chr(97 + $number % 26).'x',
            'name' => 'Extra '.$number,
            'active' => $number !== 40,
            'is_default' => false,
        ], range(0, 40));
        ManagedLocale::query()->insert($extra);

        $endpoint = '/api/v1/public/languages';
        $first = $this->getJson($endpoint)->assertOk()->assertJsonCount(50, 'data')
            ->assertJsonPath('data.0.code', 'en')->assertJsonMissingPath('meta');
        $this->assertStringContainsString('page=2>; rel="next"', (string) $first->headers->get('Link'));
        $second = $this->getJson($endpoint.'?page=2')->assertOk()->assertJsonCount(2, 'data')->assertHeaderMissing('Link');
        $codes = [...array_column($first->json('data'), 'code'), ...array_column($second->json('data'), 'code')];
        $this->assertCount(52, array_unique($codes));
        $this->assertNotContains($extra[40]['code'], $codes);
        $this->getJson($endpoint.'?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');

        $this->getJson($endpoint, ['If-None-Match' => $first->headers->get('ETag')])->assertStatus(304);
        ManagedLocale::query()->whereKey(array_column(array_slice($extra, 38), 'code'))->update(['active' => false]);
        $this->getJson($endpoint, ['If-None-Match' => $first->headers->get('ETag')])
            ->assertOk()->assertHeaderMissing('Link')->assertExactJson($first->json());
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

    public function test_grouped_dictionary_combines_shared_catalog_and_managed_overrides(): void
    {
        $this->actingAs($this->admin())->putJson('/api/v1/admin/translations/uk', [
            'entries' => [
                'navigation.public.jobs' => 'Відкриті вакансії',
                'navigation.custom' => 'Налаштування',
                'validation.required' => 'Необхідне поле',
            ],
        ])->assertOk();

        $entries = $this->getJson('/api/v1/public/translations/uk?groups[]=common&groups[]=navigation&groups[]=validation')
            ->assertOk()->assertHeader('Content-Language', 'uk')
            ->assertJsonPath('data.version', 1)->assertJsonPath('data.groups', ['common', 'navigation', 'validation'])->json('data.entries');
        $this->assertSame('Відкриті вакансії', $entries['navigation.public.jobs']);
        $this->assertSame('Адреса електронної пошти', $entries['common.email']);
        $this->assertArrayNotHasKey('navigation.custom', $entries);
        $this->assertArrayNotHasKey('validation.required', $entries);
        $this->assertArrayNotHasKey('auth.signIn', $entries);
    }

    public function test_grouped_dictionary_resolves_shared_and_managed_fallback_values(): void
    {
        $this->actingAs($this->admin());
        $this->putJson('/api/v1/admin/languages/lt', [
            'name' => 'Lietuvių',
            'active' => true,
            'is_default' => true,
        ])->assertOk();
        $this->putJson('/api/v1/admin/translations/lt', [
            'entries' => ['common.retry' => 'Bandykite iš naujo'],
        ])->assertOk();
        $this->putJson('/api/v1/admin/translations/fr', [
            'entries' => ['navigation.public.jobs' => 'Postes ouverts'],
        ])->assertOk();
        $this->putJson('/api/v1/admin/languages/fr-Latn-CA', [
            'name' => 'Français canadien',
            'active' => true,
        ])->assertOk();
        $this->putJson('/api/v1/admin/languages/zz', [
            'name' => 'Language fixture',
            'active' => true,
        ])->assertOk();

        $entries = $this->getJson('/api/v1/public/translations/fr-Latn-CA?groups[]=navigation')
            ->assertOk()->assertHeader('Content-Language', 'fr-Latn-CA')->json('data.entries');
        $this->assertSame('Postes ouverts', $entries['navigation.public.jobs']);

        $entries = $this->getJson('/api/v1/public/translations/zz?groups[]=common')
            ->assertOk()->json('data.entries');
        $this->assertSame('Bandykite iš naujo', $entries['common.retry']);
    }

    public function test_grouped_translations_read_only_the_latest_active_versions_in_fixed_queries(): void
    {
        ManagedLocale::query()->forceCreate([
            'code' => 'zz', 'name' => 'Query budget fixture', 'active' => true, 'fallback_locale' => 'lt',
        ]);
        ManagedLocale::query()->whereKey('lt')->update(['fallback_locale' => 'fr']);
        ManagedLocale::query()->whereKey('fr')->update(['active' => false]);
        $key = 'navigation.public.jobs';
        foreach ([
            ['locale' => 'lt', 'version' => 2, 'entries' => (object) [$key => 'Galiojantis vertimas']],
            ['locale' => 'lt', 'version' => 1, 'entries' => (object) [$key => 'Ankstesnis vertimas']],
            ['locale' => 'fr', 'version' => 9, 'entries' => (object) ['navigation.public.companies' => 'Inactive locale override']],
        ] as $version) {
            TranslationVersion::query()->create($version);
        }

        $languages = app(ManagedLanguage::class);
        $table = (new TranslationVersion)->getTable();
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $languages->clearFallbackCache();
            $this->assertSame($languages->activeLanguages(), $languages->activeLanguages());
            $this->assertCount(1, DB::getQueryLog());

            DB::flushQueryLog();
            $overrides = $languages->publicOverrides(['lt', 'fr']);
            $this->assertSame(['lt' => [$key => 'Galiojantis vertimas']], $overrides->all());
            $this->assertCount(1, DB::getQueryLog());

            DB::flushQueryLog();
            $entries = $this->getJson('/api/v1/public/translations/zz?groups[]=navigation')
                ->assertOk()->assertHeader('Content-Language', 'zz')->json('data.entries');
            $this->assertSame('Galiojantis vertimas', $entries[$key]);
            $this->assertNotContains('Inactive locale override', $entries);
            $this->assertCount(2, array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'], $table)));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_unknown_and_malformed_translation_groups_are_rejected(): void
    {
        $url = '/api/v1/public/translations/en';
        foreach ([
            '?groups=common' => 'groups',
            '?groups[arbitrary]=common' => 'groups',
            '?groups[]=unknown-module' => 'groups.0',
            '?groups[]=common&groups[]=common' => 'groups.0',
        ] as $query => $error) {
            $this->getJson($url.$query)->assertUnprocessable()->assertJsonValidationErrors($error);
        }
    }

    public function test_import_rejects_reserved_message_segments(): void
    {
        $this->actingAs($this->admin());
        foreach (['navigation.__proto__.jobs', 'navigation.constructor.prototype'] as $key) {
            $this->putJson('/api/v1/admin/translations/en', ['entries' => [$key => 'Fixture text']])
                ->assertUnprocessable()->assertJsonValidationErrors('entries');
        }
    }

    public function test_registry_negotiation_and_script_direction_support_new_locales(): void
    {
        $this->actingAs($this->admin());
        foreach (['ar', 'ar-Latn-EG', 'az-Arab-IR'] as $locale) {
            $this->putJson('/api/v1/admin/languages/'.$locale, ['name' => $locale, 'active' => true])->assertOk();
        }

        $header = ['Accept-Language' => 'az-Arab-IR'];
        $langs = $this->getJson('/api/v1/public/languages', $header)
            ->assertOk()->assertHeader('Content-Language', 'az-Arab-IR')->json('data');
        $langs = array_column($langs, null, 'code');
        $this->assertSame('rtl', $langs['ar']['direction']);
        $this->assertSame('rtl', $langs['az-Arab-IR']['direction']);
        $this->assertArrayNotHasKey('direction', $langs['ar-Latn-EG']);
        $this->assertArrayNotHasKey('direction', $langs['en']);
    }

    public function test_variant_negotiation_preserves_exact_tags_and_applies_parent_overrides_to_laravel(): void
    {
        $this->actingAs($this->admin());
        foreach (['ca-ES', 'ca-ES-valencia', 'lt-Latn-LT'] as $locale) {
            $this->putJson('/api/v1/admin/languages/'.$locale, ['name' => $locale, 'active' => true])->assertOk();
        }
        $this->putJson('/api/v1/admin/translations/lt', [
            'entries' => ['validation.between.numeric' => 'Tinkinta :attribute reikšmė nuo :min iki :max.'],
        ])->assertOk();

        $this->getJson('/api/v1/public/languages', ['Accept-Language' => 'ca-ES-valencia,en;q=0.5'])
            ->assertOk()->assertHeader('Content-Language', 'ca-ES-valencia');

        $response = $this->getJson('/api/v1/countries?per_page=51', ['Accept-Language' => 'lt-Latn-LT'])
            ->assertUnprocessable()->assertHeader('Content-Language', 'lt-Latn-LT');
        $this->assertStringContainsString('Tinkinta puslapio dydis reikšmė', $response->json('errors.per_page.0'));
    }

    public function test_explicit_recipient_translator_uses_overrides_without_changing_request_locale(): void
    {
        $this->actingAs($this->admin())->putJson('/api/v1/admin/languages/lt-Latn-LT', [
            'name' => 'Lietuvių',
            'active' => true,
        ])->assertOk();
        $this->putJson('/api/v1/admin/translations/lt', [
            'entries' => ['notifications.fixture' => 'Pranešimas gavėjui'],
        ])->assertOk();

        $translator = app(ManagedLanguage::class)->translatorFor('lt-Latn-LT');

        $this->assertSame('Pranešimas gavėjui', $translator->get('notifications.fixture'));
        $this->assertSame('en', app()->getLocale());
        $this->assertSame('notifications.fixture', __('notifications.fixture', [], 'lt'));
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
            $response = $this->getJson('/api/v1/countries?per_page=51', ['Accept-Language' => $locale])
                ->assertUnprocessable()
                ->assertHeader('Content-Language', $locale)
                ->assertJsonPath('errors.per_page.0', $expected);
            $this->assertContains('Accept-Language', $response->baseResponse->getVary());
        }
    }

    public function test_registry_upgrade_preserves_admin_name_activation_and_default(): void
    {
        ManagedLocale::query()->whereKey('en')->update(['is_default' => false]);
        ManagedLocale::query()->whereKey('pl')->update([
            'name' => 'Polski (JobBoard)',
            'active' => true,
            'is_default' => true,
        ]);
        ManagedLocale::query()->whereKey('lv')->update(['active' => false]);
        ManagedLocale::query()->whereKey('de')->delete();

        $migration = require database_path('migrations/2026_12_22_000100_register_supported_interface_languages.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'de', 'name' => 'Deutsch', 'active' => true, 'is_default' => false]);
        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'pl', 'name' => 'Polski (JobBoard)', 'active' => true, 'is_default' => true]);
        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'lv', 'active' => false]);
        $this->assertSame(['pl'], ManagedLocale::query()->where('is_default', true)->pluck('code')->all());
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
