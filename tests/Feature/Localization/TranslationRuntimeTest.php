<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Models\Localization\ManagedLocale;
use App\Models\Localization\TranslationVersion;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Spatie\TranslationLoader\TranslationLoaderManager;
use Tests\TestCase;

final class TranslationRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_strict_translation_check_counts_direct_translations_for_the_selected_locale(): void
    {
        ManagedLocale::query()->insert([
            'code' => 'sv',
            'name' => 'Svenska',
            'active' => true,
            'fallback_locale' => 'en',
        ]);

        $this->artisan('translations:coverage', ['--locale' => 'sv'])
            ->expectsOutputToContain('"translated": 0')
            ->assertSuccessful();
        $this->artisan('translations:check', ['--locale' => 'sv'])
            ->expectsOutputToContain('"translated": 0')
            ->assertFailed();
        $this->artisan('translations:check', ['--all' => true])
            ->expectsOutputToContain('"locale": "sv"')
            ->assertFailed();
        ManagedLocale::query()->where('code', 'sv')->update(['active' => false]);
        $status = Artisan::call('translations:check', ['--all' => true]);
        $this->assertSame(0, $status, Artisan::output());
        $this->artisan('translations:check', ['--locale' => 'lt'])->assertSuccessful();
        $this->artisan('translations:check', ['--locale' => 'lt', '--all' => true])->assertExitCode(2);
    }

    public function test_public_localization_operates_during_a_deployment_with_the_previous_language_schema(): void
    {
        $migration = require database_path('migrations/2026_12_24_020100_extend_translation_languages_and_access.php');
        $migration->down();

        $this->getJson('/api/v1/public/languages', ['Accept-Language' => 'lt'])
            ->assertOk()->assertHeader('Content-Language', 'lt')->assertJsonPath('data.0.code', 'en');
        $response = $this->getJson('/api/v1/public/translations/lt?groups[]=navigation');
        $response->assertOk()->assertJsonPath('data.locale', 'lt');
        $this->assertSame('Prisijungti', $response->json('data.entries')['navigation.login']);
        $this->getJson('/api/v1/public/translations-manifest/lt?groups[]=navigation')->assertOk();
    }

    public function test_lithuanian_files_precede_an_english_override_and_overrides_are_locale_specific(): void
    {
        $languages = app(ManagedLanguage::class);
        $original = $languages->translatorFor('lt')->get('validation.required');
        $this->putPublication('en', 1, ['validation.required' => 'English override for :attribute.']);

        $this->assertInstanceOf(TranslationLoaderManager::class, app('translation.loader'));
        $this->assertSame($original, $languages->translatorFor('lt')->get('validation.required'));
        $this->assertSame('English override for :attribute.', $languages->translatorFor('en')->get('validation.required'));
        $this->assertSame('en', app()->getLocale());

        $this->putPublication('lt', 1, ['validation.required' => 'Privalomas laukas :attribute.']);
        $this->assertSame('Privalomas laukas :attribute.', $languages->translatorFor('lt')->get('validation.required'));
    }

    public function test_group_manifest_changes_after_publication_and_revalidates_by_etag(): void
    {
        $url = '/api/v1/public/translations-manifest/lt?groups%5B%5D=navigation';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('data.locale', 'lt');
        $etag = $first->headers->get('ETag');
        $this->assertNotNull($etag);
        $this->getJson($url, ['If-None-Match' => $etag])->assertNoContent(304);

        $this->putPublication('lt', 1, ['navigation.public.jobs' => 'Skelbiami darbai']);
        $this->getJson($url, ['If-None-Match' => $etag])->assertOk()->assertJsonPath('data.version', 1);
        $entries = $this->getJson('/api/v1/public/translations/lt?groups[]=navigation')->assertOk()->json('data.entries');
        $this->assertSame('Skelbiami darbai', $entries['navigation.public.jobs']);
    }

    public function test_grouped_plural_provenance_revalidates_even_when_the_local_publication_has_identical_text(): void
    {
        ManagedLocale::query()->insert([
            'code' => 'de-CH', 'name' => 'Deutsch (Schweiz)', 'active' => true, 'fallback_locale' => 'fr',
        ]);
        $key = 'notifications.unreadCount';
        $literal = 'notifications.inbox.intro';
        $this->putPublication('fr', 1, [$literal => 'Réponses | Suivi']);
        $dictionary = '/api/v1/public/translations/de-CH?groups[]=notifications';
        $manifest = '/api/v1/public/translations-manifest/de-CH?groups[]=notifications';
        $fallback = $this->getJson($dictionary)->assertOk();
        $this->assertSame([$key => 'fr'], array_intersect_key($fallback->json('data.plural_locales') ?? [], [$key => true]));
        $this->assertSame('Réponses | Suivi', $fallback->json('data.entries')[$literal]);
        $this->assertArrayNotHasKey($literal, $fallback->json('data.plural_locales'));
        $text = $fallback->json('data.entries')[$key];
        $first = $this->getJson($manifest)->assertOk();
        $etag = $first->headers->get('ETag');
        $this->getJson($manifest, ['If-None-Match' => $etag])->assertNoContent(304);

        $this->actingAs($this->admin());
        $input = ['locale' => 'de-CH', 'key' => $key, 'expected_revision' => 0];
        $workspace = '/api/v1/admin/translation-workspace';
        $this->putJson($workspace.'/drafts', $input + ['text' => $text])->assertOk();
        foreach (['review' => 1, 'approve' => 2, 'publish' => 3] as $transition => $revision) {
            $this->postJson($workspace.'/'.$transition, [...$input, 'expected_revision' => $revision])->assertOk();
        }

        $fresh = $this->getJson($dictionary)->assertOk();
        $this->assertSame($text, $fresh->json('data.entries')[$key]);
        $this->assertArrayNotHasKey($key, $fresh->json('data.plural_locales') ?? []);
        $updated = $this->getJson($manifest, ['If-None-Match' => $etag])->assertOk();
        $this->assertNotSame($first->json('data.groups.0.revision'), $updated->json('data.groups.0.revision'));
        $this->getJson('/api/v1/public/translations/de-CH')->assertOk()->assertJsonMissingPath('data.plural_locales');
        $this->getJson('/api/v1/public/translations/de-CH?groups[]=navigation')->assertOk()->assertJsonMissingPath('data.plural_locales');
    }

    public function test_published_and_installed_php_translations_use_the_configured_portal_name(): void
    {
        config(['app.name' => 'Élan & Work']);
        $key = 'enums.application_method.internal.label';
        $this->assertSame('Apply on Élan & Work', __($key, locale: 'en'));
        $this->putPublication('lt', 1, [$key => 'Kandidatuoti per {appName}']);
        $translator = app(ManagedLanguage::class)->translatorFor('lt');
        $this->assertSame('Kandidatuoti per Élan & Work', $translator->get($key));
    }

    public function test_laravel_choice_keeps_range_selectors_and_named_placeholder_casing(): void
    {
        $key = 'notifications.reset_password.expiry';
        $line = '{0}No updates for :Name|[1,2]:count update for :name|[3,*]:count updates for :NAME';
        $this->putPublication('en', 1, [$key => $line]);
        $translator = app(ManagedLanguage::class)->translatorFor('en');
        foreach ([
            0 => 'No updates for Aistė',
            1 => '1 update for aistė',
            2 => '2 update for aistė',
            3 => '3 updates for AISTĖ',
        ] as $count => $expected) {
            $this->assertSame($expected, $translator->choice($key, $count, ['name' => 'aistė']));
        }
    }

    public function test_language_manager_persists_metadata_and_protects_fallbacks_and_activation(): void
    {
        $this->actingAs($this->admin(AdminLevel::TranslationManager));
        $this->putJson('/api/v1/admin/languages/ar', [
            'name' => 'Arabic', 'native_name' => 'العربية', 'active' => false,
            'direction' => 'rtl', 'fallback_locale' => 'lt', 'sort_order' => 80,
            'is_required' => false, 'labels' => ['lt' => 'Arabų'],
        ])->assertOk()->assertJsonPath('data.direction', 'rtl')->assertJsonPath('data.labels.lt', 'Arabų');

        $this->putJson('/api/v1/admin/languages/ar', [
            'name' => 'Arabic', 'active' => true, 'is_required' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('active');
        $this->getJson('/api/v1/public/translations/ar?groups[]=navigation')->assertNotFound();

        $this->putJson('/api/v1/admin/languages/lt', [
            'name' => 'Lietuvių', 'active' => true, 'fallback_locale' => 'lv',
        ])->assertOk();
        $this->putJson('/api/v1/admin/languages/lv', [
            'name' => 'Latviešu', 'active' => true, 'fallback_locale' => 'lt',
        ])->assertUnprocessable()->assertJsonValidationErrors('fallback_locale');
        $this->putJson('/api/v1/admin/languages/lv', ['name' => 'Latviešu', 'active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('active');

        $this->putJson('/api/v1/admin/translations/lt', ['entries' => ['navigation.public.jobs' => 'Sveiki']])->assertForbidden();
    }

    private function putPublication(string $locale, int $version, array $entries): void
    {
        TranslationVersion::query()->insert([
            'locale' => $locale, 'version' => $version, 'entries' => json_encode($entries, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
