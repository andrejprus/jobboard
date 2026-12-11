<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Models\Localization\TranslationVersion;
use App\Models\Localization\TranslatorGrant;
use App\Models\TranslationManagement\TranslationRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class TranslationAuditTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace';

    private const KEY = 'common.ui.search';

    private ?string $fixture = null;

    public function test_editor_rows_expose_safe_locations_and_source_metadata(): void
    {
        $this->publishUsage([
            self::KEY => [
                ['file' => 'resources/js/components/Search.vue', 'line' => 28, 'kind' => 'static'],
                ['file' => 'app/Notifications/Ready.php', 'line' => 14, 'kind' => 'dynamic'],
                ['file' => '/Users/private/example.php', 'line' => 1, 'kind' => 'static'],
                ['file' => 'app/../.env', 'line' => 2, 'kind' => 'static'],
            ],
        ]);

        $this->getJson(self::API.'/audit?locale=lt')->assertUnauthorized();
        $this->actingAs($this->admin())->getJson(self::API.'?locale=lt&q='.self::KEY)->assertOk()
            ->assertJsonPath('data.0.key', self::KEY)
            ->assertJsonPath('data.0.source_locale', 'en')
            ->assertJsonPath('data.0.namespace', null)
            ->assertJsonPath('data.0.message_format', 'plain_text')
            ->assertJsonPath('data.0.reference_status', 'static')
            ->assertJsonCount(2, 'data.0.usage_locations')
            ->assertJsonPath('data.0.usage_locations.0.file', 'resources/js/components/Search.vue')
            ->assertJsonPath('data.0.usage_locations.0.line', 28);
    }

    public function test_coverage_and_recent_publications_are_scoped_and_ignore_unrelated_changes(): void
    {
        $this->publishUsage([self::KEY => [['file' => 'resources/js/components/Search.vue', 'line' => 28, 'kind' => 'static']]]);
        $translator = $this->admin(AdminLevel::Translator);
        TranslatorGrant::query()->insert([
            'user_id' => $translator->id,
            'locales' => json_encode(['lt'], JSON_THROW_ON_ERROR),
            'domains' => json_encode([TranslationDomain::Frontend->value], JSON_THROW_ON_ERROR),
        ]);
        TranslationVersion::query()->insert([
            $this->publication(1, [self::KEY => 'Ieškoti', 'validation.required' => 'Privalomas laukas :attribute']),
            $this->publication(2, [self::KEY => 'Ieškoti', 'validation.required' => 'Įrašykite :attribute']),
        ]);
        TranslationRevision::query()->insert([
            'locale' => 'lt', 'key' => self::KEY, 'revision' => 1,
            'status' => 'published', 'previous_status' => 'approved', 'source' => 'manual',
            'text' => 'Ieškoti', 'source_hash' => str_repeat('0', 64), 'created_at' => now(),
        ]);

        $this->actingAs($translator)->getJson(self::API.'/audit?locale=lt')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.locale', 'lt')
            ->assertJsonPath('data.registry_available', true)
            ->assertJsonPath('data.counts.outdated', 1)
            ->assertJsonPath('data.counts.published', 1)
            ->assertJsonCount(1, 'data.domains')
            ->assertJsonPath('data.domains.0.domain', 'frontend')
            ->assertJsonCount(1, 'data.publications')
            ->assertJsonPath('data.publications.0.version', 1)
            ->assertJsonPath('data.publications.0.translated_keys', 1);
        $this->getJson(self::API.'/audit?locale=de')->assertForbidden();
        $this->getJson(self::API.'/audit?locale=lt&domain=validation')->assertForbidden();
        $this->getJson(self::API.'/audit?locale=lt&domain=unrecognized')->assertUnprocessable();
    }

    public function test_coverage_remains_available_when_the_usage_manifest_is_unavailable(): void
    {
        config(['translation-usage.path' => '/missing/translation-usage.json']);
        $this->actingAs($this->admin())->getJson(self::API.'/audit?locale=lt&domain=enums')->assertOk()
            ->assertJsonPath('data.registry_available', false)
            ->assertJsonPath('data.unreferenced_candidates', null)
            ->assertJsonPath('data.domains.0.domain', 'enums');
    }

    public function test_admin_metadata_distinguishes_the_installed_message_formats(): void
    {
        $this->actingAs($this->admin());
        foreach ([
            'validation.required' => 'laravel_message',
            'notifications.reset_password.expiry' => 'laravel_plural',
            'jobs.search.total' => 'vue_message',
            self::KEY => 'plain_text',
        ] as $key => $format) {
            $matches = $this->getJson(self::API.'?locale=en&q='.rawurlencode($key))->assertOk()->json('data');
            $row = collect($matches)->firstWhere('key', $key);
            $this->assertNotNull($row);
            $this->assertSame($format, $row['message_format']);
            $this->assertSame(hash('sha256', $row['source_text']), $row['source_hash']);
        }
    }

    private function publishUsage(array $references): void
    {
        $this->fixture = tempnam(sys_get_temp_dir(), 'jobboard-usage-');
        file_put_contents($this->fixture, json_encode(['schema' => 1, 'references' => $references], JSON_THROW_ON_ERROR));
        config(['translation-usage.path' => $this->fixture]);
    }

    private function publication(int $version, array $entries): array
    {
        return [
            'locale' => 'lt', 'version' => $version, 'entries' => json_encode($entries, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ];
    }

    protected function tearDown(): void
    {
        if ($this->fixture !== null) {
            unlink($this->fixture);
        }
        parent::tearDown();
    }
}
