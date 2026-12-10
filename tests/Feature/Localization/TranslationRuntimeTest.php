<?php

namespace Tests\Feature\Localization;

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

    private function putPublication(string $locale, int $version, array $entries): void
    {
        DB::table('translation_versions')->insert([
            'locale' => $locale, 'version' => $version, 'entries' => json_encode($entries, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
