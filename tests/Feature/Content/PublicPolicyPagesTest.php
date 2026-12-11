<?php

namespace Tests\Feature\Content;

use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
use App\Services\ContentManagement\PlatformContentRevisions;
use Database\Seeders\PublicPoliciesSeeder;
use Database\Seeders\RegistrationTermsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PublicPolicyPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_translations_match_the_first_html_api_and_reciprocal_metadata(): void
    {
        $this->withoutVite();
        config(['app.name' => 'Élan "Work" & Co']);
        $this->seed(PublicPoliciesSeeder::class);
        $locales = ManagedLocale::query()->where('active', true)->pluck('code');

        foreach (['privacy', 'terms', 'cookies', 'accessibility'] as $slug) {
            foreach ($locales as $locale) {
                $response = $this->getJson("/api/v1/public/content/$slug?locale=$locale")
                    ->assertOk()->assertHeader('Content-Language', $locale)->assertJsonPath('data.locale', $locale);
                $document = $response->json('data');
                if ($slug === 'terms') {
                    $this->assertStringContainsString(config('app.name'), $document['title']);
                    $this->assertStringContainsString(config('app.name'), $document['body']);
                }
                $this->assertStringNotContainsString('{appName}', json_encode($document, JSON_THROW_ON_ERROR));
                $section = $document['body_document']['content'][1]['content'][0]['text'];
                $canonical = rtrim(config('app.url'), '/')."/$slug?lang=$locale";
                $this->get("/$slug?lang=$locale")
                    ->assertOk()->assertHeader('Content-Language', $locale)->assertSee($document['title'])->assertSee(config('app.name'))
                    ->assertSee('<h2>'.e($section).'</h2>', false)
                    ->assertSee('rel="canonical" href="'.$canonical.'"', false)
                    ->assertSee('hreflang="lt"', false)->assertSee('hreflang="en"', false)
                    ->assertSee('href="/contact?category=', false);
            }
        }
        $this->get('/sitemaps/pages.xml')->assertOk()->assertSee('/privacy?lang=lt')->assertSee('/accessibility?lang=en');
    }

    public function test_previous_system_policy_is_upgraded_in_place_and_editorial_text_is_preserved(): void
    {
        $this->seed(PublicPoliciesSeeder::class);
        $revisions = app(PlatformContentRevisions::class);
        foreach (['terms', 'privacy'] as $slug) {
            $current = $revisions->forLocale($slug, 'en')->firstOrFail();
            $title = str_replace('{appName}', 'JobBoard', $current->title);
            $body = str_replace('{appName}', 'JobBoard', $current->body);
            $document = str_replace('{appName}', 'JobBoard', $current->body_document);
            if ($slug === 'privacy') {
                $body .= ' Editorial amendment.';
            }
            $revisions->project($slug, 'en', $title, $body, $document, true);
            $revisions->append(null, $slug, 'en', 2, TranslationStatus::Published, $title, $body, $document);
        }

        $migration = require database_path('migrations/2026_12_27_000090_parameterize_system_policy_brand.php');
        $migration->up();
        $migration->up();
        config(['app.name' => 'River & Stone']);
        $first = $this->getJson('/api/v1/public/content/terms?locale=en')->assertOk()
            ->assertJsonPath('data.title', 'River & Stone terms of use')->json('data.version');
        config(['app.name' => 'Stone & River']);
        $second = $this->getJson('/api/v1/public/content/terms?locale=en')->assertOk()
            ->assertJsonPath('data.title', 'Stone & River terms of use')->json('data.version');
        $this->assertNotSame($first, $second);
        $this->assertSame(3, $revisions->forLocale('terms', 'en')->max('version'));
        $this->assertSame(2, $revisions->forLocale('privacy', 'en')->max('version'));
        $this->assertStringEndsWith('Editorial amendment.', $this->getJson('/api/v1/public/content/privacy?locale=en')->json('data.body'));
    }

    public function test_upgrade_replaces_only_the_shipped_terms_and_preserves_existing_editorial_material(): void
    {
        $this->withoutVite();
        $this->seed(RegistrationTermsSeeder::class);
        $original = $this->getJson('/api/v1/public/content/terms?locale=en')->json('data.version');

        Sanctum::actingAs($this->seeker());
        $this->putJson('/api/v1/admin/content/privacy/lt', ['title' => 'Draft', 'body' => 'Private draft', 'published' => false])
            ->assertForbidden();
        Sanctum::actingAs($this->admin());
        $this->putJson('/api/v1/admin/content/privacy/lt', ['title' => 'Draft', 'body' => 'Private draft', 'published' => false])
            ->assertOk();
        $this->putJson('/api/v1/admin/content/terms/lt', ['title' => 'Editor', 'body' => 'Editorial rules', 'published' => true])
            ->assertOk();

        $this->seed(PublicPoliciesSeeder::class);
        $count = PlatformContentRevision::query()->count();
        $latest = $this->getJson('/api/v1/public/content/terms?locale=en')->assertOk()->json('data.version');
        $this->assertNotSame($original, $latest);
        $this->assertDatabaseHas(PlatformContentRevision::class, ['slug' => 'terms', 'locale' => 'en', 'version' => 1]);
        $this->assertDatabaseHas(PlatformContentRevision::class, ['slug' => 'terms', 'locale' => 'en', 'version' => 2]);
        $this->travel(1)->day();
        $this->seed(PublicPoliciesSeeder::class);
        $this->assertDatabaseCount(PlatformContentRevision::class, $count);
        $this->assertDatabaseHas(EditorialPublication::class, ['slug' => 'privacy', 'locale' => 'lt', 'published_at' => null, 'body' => 'Private draft']);
        $this->getJson('/api/v1/public/content/terms?locale=en')->assertJsonPath('data.version', $latest);
        $this->getJson('/api/v1/public/content/terms?locale=lt')->assertJsonPath('data.body', 'Editorial rules');
        $this->get('/privacy?lang=lt')->assertOk()->assertDontSee('Private draft')
            ->assertHeader('X-Robots-Tag', 'noindex, follow')->assertSee('lang="en"', false);
        $this->get('/privacy?lang=en')->assertOk()->assertDontSee('hreflang="lt"', false);
        $this->get('/sitemaps/pages.xml')->assertOk()->assertDontSee('/privacy?lang=lt')->assertSee('/privacy?lang=en');
    }
}
