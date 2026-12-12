<?php

namespace Tests\Feature\Seo;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InformationPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_information_pages_name_the_portal_in_the_first_html(): void
    {
        $this->withoutVite();
        config(['app.name' => 'Fixture Portal']);

        $this->get('/about?lang=en')->assertOk()->assertSee('Welcome to Fixture Portal!')->assertDontSee('{appName}', false);
        $this->get('/contact?lang=en')->assertOk()->assertDontSee('{appName}', false);
        $this->get('/faq?lang=en')->assertOk()->assertSee('on Fixture Portal.')->assertDontSee('{appName}', false);
        $this->get('/terms?lang=en')->assertOk()->assertSee('Use Fixture Portal to search for work')->assertDontSee('{appName}', false);
    }

    public function test_mobile_app_page_has_server_content_without_offering_a_download(): void
    {
        $this->withoutVite();
        config(['app.name' => 'Fixture Portal']);

        $this->get('/mobile-app?lang=en')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('id="public-page-content"', false)
            ->assertSee('Fixture Portal on Android')
            ->assertSee('changes to the website appear in the app')
            ->assertSee('Find work that fits your life')
            ->assertSee('APK is being prepared')
            ->assertSee('href="/jobs?lang=en"', false)
            ->assertDontSee('.apk', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertDontSee('{appName}', false);
        $this->get('/mobile-app?lang=lt')->assertOk()->assertSee('Fixture Portal „Android“ telefone');
    }

    public function test_mobile_app_server_page_lists_every_feature_of_the_vue_page(): void
    {
        $this->withoutVite();
        $source = file_get_contents(resource_path('js/modules/public/content/appFeatures.ts'));
        preg_match_all("/(?:titleKey|descriptionKey): '([^']+)'/", $source, $keys);
        $english = json_decode(file_get_contents(resource_path('js/localization/locales/en.json')), true, flags: JSON_THROW_ON_ERROR);

        $response = $this->get('/mobile-app?lang=en')->assertOk();
        $this->assertNotEmpty($keys[1]);
        foreach ($keys[1] as $key) {
            $response->assertSee($english[$key]);
        }
    }
}
