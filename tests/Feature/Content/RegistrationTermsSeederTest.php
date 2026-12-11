<?php

namespace Tests\Feature\Content;

use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
use Database\Seeders\RegistrationTermsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RegistrationTermsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_terms_are_published_in_active_languages_and_keep_the_same_version_on_repeat(): void
    {
        config(['app.name' => 'Example Café']);
        $this->getJson('/api/v1/public/content/terms?locale=en')->assertNotFound();
        $this->seed(RegistrationTermsSeeder::class);

        $locales = ManagedLocale::query()->where('active', true)->pluck('code');
        foreach ($locales as $locale) {
            $document = $this->getJson('/api/v1/public/content/terms?locale='.$locale)
                ->assertOk()->assertHeader('Content-Language', $locale)->assertJsonPath('data.locale', $locale);
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $document->json('data.version'));
            $this->assertStringContainsString('Example Café', $document->json('data.title'));
            $this->assertNotEmpty($document->json('data.body'));
        }

        $version = $this->getJson('/api/v1/public/content/terms?locale=en')->json('data.version');
        $this->travel(1)->day();
        $this->seed(RegistrationTermsSeeder::class);
        $this->getJson('/api/v1/public/content/terms?locale=en')->assertOk()->assertJsonPath('data.version', $version);
        $this->assertDatabaseCount(PlatformContentRevision::class, ManagedLocale::query()->count());
    }

    public function test_installation_preserves_an_existing_draft_and_published_editorial_text(): void
    {
        Sanctum::actingAs($this->admin());
        $route = '/api/v1/admin/content/terms/lt';
        $terms = ['title' => 'Taisyklės', 'body' => 'Redaktoriaus parengtos sąlygos.'];
        $this->putJson($route, [...$terms, 'published' => false])->assertOk();

        $this->seed(RegistrationTermsSeeder::class);
        $this->getJson('/api/v1/public/content/terms?locale=lt')->assertNotFound();

        $this->putJson($route, [...$terms, 'published' => true])->assertOk();
        $this->seed(RegistrationTermsSeeder::class);
        $this->getJson('/api/v1/public/content/terms?locale=lt')->assertOk()->assertJsonPath('data.body', $terms['body']);
        $this->assertDatabaseCount(PlatformContentRevision::class, 2);
    }
}
