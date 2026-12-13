<?php

namespace Tests\Feature\Seo;

use App\Enums\Identity\AdminLevel;
use App\Enums\Seo\SeoTemplateType;
use App\Models\Seo\SeoTemplate;
use App\Models\Users\User;
use App\Services\Seo\SeoConfiguration;
use Database\Seeders\SeoSettingsSeeder;
use Database\Seeders\SeoTemplatesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SeoManagementTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/seo';

    public function test_permissions_and_multilingual_configuration_reads(): void
    {
        $this->getJson(self::API.'/settings')->assertUnauthorized();
        $this->actingAs(User::factory()->admin(AdminLevel::Moderator)->create())->getJson(self::API.'/settings')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson(self::API.'/settings', [
            'locale' => 'lt', 'site_name' => 'Darbo skelbimai', 'indexing_enabled' => false,
        ])->assertCreated();
        $this->postJson(self::API.'/templates', [
            'locale' => 'lt', 'type' => 'job', 'title' => '{title} · {site_name}',
        ])->assertCreated();
        $item = $this->postJson(self::API.'/metadata', [
            'locale' => 'lt', 'path' => '/jobs', 'title' => 'Darbo pasiūlymai', 'robots' => 'noindex,follow',
        ])->assertCreated();
        $id = $item->json('data.id');
        $this->patchJson(self::API."/metadata/{$id}", [
            'locale' => 'lt', 'path' => '/jobs', 'title' => 'Aktyvūs darbo pasiūlymai', 'version' => 1,
        ])->assertOk()->assertJsonPath('data.version', 2);
        $this->patchJson(self::API."/metadata/{$id}", [
            'locale' => 'lt', 'path' => '/jobs', 'title' => 'Pasenęs įrašas', 'version' => 1,
        ])->assertConflict()->assertHeader('X-Error-Code', 'seo_admin.errors.stale');
        $this->getJson(self::API.'/revisions?section=metadata')
            ->assertOk()->assertJsonPath('data.0.operation', 'updated')->assertJsonPath('data.0.record_id', $id);

        $seo = app(SeoConfiguration::class);
        $this->assertFalse($seo->settings('lt')['indexing_enabled']);
        $this->assertTrue($seo->settings('en')['indexing_enabled']);
        $this->assertSame('{title} · {site_name}', $seo->template('job', 'lt')['title']);
        $this->assertSame('Aktyvūs darbo pasiūlymai', $seo->overrides('/jobs', 'lt')['title']);
        $this->assertSame([], $seo->overrides('/jobs', 'en'));
    }

    public function test_preview_does_not_save_and_rejects_non_public_values(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(self::API.'/preview/templates', [
            'locale' => 'en', 'type' => 'job', 'title' => '{title} · {site_name}',
            'context' => ['title' => 'Platform engineer', 'site_name' => 'JobBoard'],
        ])->assertOk()->assertJsonPath('data.title', 'Platform engineer · JobBoard');
        $this->assertDatabaseCount(SeoTemplate::class, 0);

        $this->postJson(self::API.'/metadata', [
            'locale' => 'en', 'path' => '/admin/users', 'canonical_path' => '//other.example/jobs',
            'og_image_path' => '//other.example/image.png', 'robots' => 'index,follow',
        ])->assertUnprocessable()->assertJsonValidationErrors(['path', 'canonical_path', 'og_image_path', 'robots']);
        $this->postJson(self::API.'/metadata', [
            'locale' => 'en', 'path' => '/jobs', 'canonical_path' => '/jobs/missing-canonical-target',
        ])->assertConflict()->assertHeader('X-Error-Code', 'seo_admin.errors.target_missing');
        $this->postJson(self::API.'/templates', [
            'locale' => 'en', 'type' => 'job', 'title' => '{unexpected}',
        ])->assertUnprocessable()->assertJsonValidationErrors('title');
    }

    public function test_only_approved_useful_landings_are_public_or_indexable(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $payload = [
            'locale' => 'en', 'slug' => 'engineering-roles', 'title' => 'Engineering roles',
            'summary' => 'Find engineering work including platform and infrastructure roles.',
            'body' => 'Compare responsibilities, location and working arrangements for engineering roles. Follow the filtered search to find current vacancies and the application instructions provided by each employer.',
            'search_path' => '/jobs?q=engineer&work_mode=remote', 'indexable' => true,
        ];
        $id = $this->postJson(self::API.'/landings', $payload)->assertCreated()->json('data.id');
        $seo = app(SeoConfiguration::class);
        $this->assertNull($seo->publishedLanding('engineering-roles', 'en'));
        $this->postJson(self::API."/landings/{$id}/publish", ['version' => 1, 'approved' => false])->assertUnprocessable();
        $this->postJson(self::API."/landings/{$id}/publish", ['version' => 1, 'approved' => true])
            ->assertOk()->assertJsonPath('data.approved', true);
        $this->assertCount(1, $seo->indexableLandings('en'));
        $this->assertNull($seo->publishedLanding('engineering-roles', 'lt'));
        $this->assertSame($payload['search_path'], $seo->publishedLanding('engineering-roles', 'en')->search_path);

        $this->patchJson(self::API."/landings/{$id}", [
            ...$payload, 'body' => $payload['body'].' Read eligibility requirements before applying.', 'version' => 2,
        ])->assertOk()->assertJsonPath('data.approved', false);
        $this->assertSame($payload['body'], $seo->publishedLanding('engineering-roles', 'en')->body);
        $this->postJson(self::API."/landings/{$id}/unpublish", ['version' => 3])
            ->assertOk()->assertJsonPath('data.published_at', null);
        $this->assertCount(0, $seo->indexableLandings('en'));
        $this->postJson(self::API.'/landings', [...$payload, 'slug' => 'other', 'search_path' => '/jobs?unexpected=x'])
            ->assertUnprocessable()->assertJsonValidationErrors('search_path');
    }

    public function test_redirects_reject_loops_chains_private_routes_and_offsite_targets(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(self::API.'/redirects', [
            'source_path' => '/jobs/old-jobs', 'target_path' => '/jobs', 'status' => 301, 'enabled' => true,
        ])->assertCreated();
        $this->postJson(self::API.'/redirects', [
            'source_path' => '/jobs', 'target_path' => '/jobs/old-jobs', 'status' => 302, 'enabled' => true,
        ])->assertConflict();
        $this->postJson(self::API.'/redirects', [
            'source_path' => '/jobs/outdated', 'target_path' => '/jobs/old-jobs', 'status' => 302, 'enabled' => true,
        ])->assertConflict();
        $this->postJson(self::API.'/redirects', [
            'source_path' => '/login', 'target_path' => 'https://other.example/jobs', 'status' => 303, 'enabled' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['source_path', 'target_path', 'status']);
        $this->assertSame('/jobs', app(SeoConfiguration::class)->redirect('/jobs/old-jobs')->target_path);
    }

    public function test_provider_status_and_processing_are_safe_without_credentials(): void
    {
        Http::fake();
        config([
            'seo-indexing.enabled' => false,
            'seo-indexing.search_console_property' => null,
            'seo-indexing.bing_site_url' => null,
        ]);
        $this->actingAs(User::factory()->admin(AdminLevel::Moderator)->create());
        $this->postJson(self::API.'/indexing/process')->assertForbidden();
        $this->postJson(self::API.'/indexing/providers/refresh')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson(self::API.'/indexing')->assertOk()
            ->assertJsonPath('summary.providers.google_search_console.status', 'not_configured')
            ->assertJsonPath('summary.providers.bing_webmaster.metrics', null);
        $this->postJson(self::API.'/indexing/providers/refresh')->assertOk()
            ->assertJsonPath('data.bing_webmaster.status', 'not_configured');
        $this->postJson(self::API.'/indexing/process', ['limit' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->postJson(self::API.'/indexing/process', ['limit' => 1])->assertOk()->assertJsonPath('data.sent', 0);
        Http::assertNothingSent();
    }

    public function test_template_seeding_covers_built_in_languages_and_preserves_saved_changes(): void
    {
        $this->seed([SeoSettingsSeeder::class, SeoTemplatesSeeder::class]);
        $this->assertSame(
            ['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'],
            SeoTemplate::query()->where('type', 'job')->orderBy('locale')->pluck('locale')->all(),
        );
        $template = SeoTemplate::query()->where(['type' => 'job', 'locale' => 'lt'])->firstOrFail();
        $template->update(['data' => ['title' => 'Redaguotas šablonas']]);

        $this->seed([SeoSettingsSeeder::class, SeoTemplatesSeeder::class]);
        $this->assertSame(['title' => 'Redaguotas šablonas'], $template->refresh()->data);
        $this->assertDatabaseCount(SeoTemplate::class, 12 * count(SeoTemplateType::values()));
    }
}
