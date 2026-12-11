<?php

namespace Tests\Feature\Content;

use App\Models\ContentManagement\EditorialPublication;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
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
        $this->seed(PublicPoliciesSeeder::class);
        $locales = ManagedLocale::query()->where('active', true)->pluck('code');

        foreach (['privacy', 'terms', 'cookies', 'accessibility'] as $slug) {
            foreach ($locales as $locale) {
                $response = $this->getJson("/api/v1/public/content/$slug?locale=$locale")
                    ->assertOk()->assertHeader('Content-Language', $locale)->assertJsonPath('data.locale', $locale);
                $document = $response->json('data');
                $section = $document['body_document']['content'][1]['content'][0]['text'];
                $canonical = rtrim(config('app.url'), '/')."/$slug?lang=$locale";
                $this->get("/$slug?lang=$locale")
                    ->assertOk()->assertHeader('Content-Language', $locale)->assertSee($document['title'])
                    ->assertSee('<h2>'.e($section).'</h2>', false)
                    ->assertSee('rel="canonical" href="'.$canonical.'"', false)
                    ->assertSee('hreflang="lt"', false)->assertSee('hreflang="en"', false)
                    ->assertSee('href="/contact?category=', false);
            }
        }
        $this->get('/sitemaps/pages.xml')->assertOk()->assertSee('/privacy?lang=lt')->assertSee('/accessibility?lang=en');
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
