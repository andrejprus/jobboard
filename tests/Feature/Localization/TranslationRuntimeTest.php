<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\TranslationLoader\TranslationLoaderManager;
use Tests\TestCase;

final class TranslationRuntimeTest extends TestCase
{
    use RefreshDatabase;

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
        DB::table('translation_versions')->insert([
            'locale' => $locale, 'version' => $version, 'entries' => json_encode($entries, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
