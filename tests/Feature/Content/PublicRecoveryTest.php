<?php

namespace Tests\Feature\Content;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class PublicRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_errors_keep_the_status_and_never_serve_diagnostics_even_with_debug_enabled(): void
    {
        $this->withoutVite();
        config(['app.debug' => true]);
        foreach ([401, 403, 404, 419, 429, 500, 503] as $status) {
            Route::get('/fixture-recovery-'.$status, static function () use ($status): never {
                if ($status === 500) {
                    throw new RuntimeException('SELECT private_value FROM /internal/config.php');
                }

                abort($status, 'SELECT private_value FROM /internal/config.php', in_array($status, [429, 503], true) ? ['Retry-After' => '60'] : []);
            });
            $response = $this->get('/fixture-recovery-'.$status, ['Accept-Language' => 'lt']);
            $response->assertStatus($status)->assertHeader('Content-Language', 'lt')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('class="recovery-shell"', false)
                ->assertSee('href="/help"', false)->assertDontSee('private_value')->assertDontSee('/internal/config.php');
            if (in_array($status, [429, 503], true)) {
                $response->assertHeader('Retry-After', '60');
            }
        }
        $this->get('/missing-document-for-recovery-test')->assertNotFound()->assertSee('class="recovery-shell"', false);
    }

    public function test_post_failures_keep_a_safe_get_link_and_do_not_offer_to_resubmit_the_post(): void
    {
        Route::post('/fixture-post-recovery', static fn () => abort(419));
        $this->post('/fixture-post-recovery')->assertStatus(419)->assertSee('href="/"', false)
            ->assertDontSee('data-pwa-retry', false)->assertDontSee('fixture-post-recovery');
    }

    public function test_a_missing_public_page_uses_the_site_shell_with_a_server_rendered_recovery(): void
    {
        $this->withoutVite();
        $this->get('/fixture-page-that-does-not-exist', ['Accept-Language' => 'lt'])
            ->assertNotFound()->assertHeader('Content-Language', 'lt')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('id="app"', false)->assertSee('data-status="404"', false)
            ->assertSee('href="/help"', false)->assertSee(__('runtime.error_page.titles.404', locale: 'lt'));
        $this->getJson('/api/v1/nonexistent-fixture-route')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_a_forbidden_document_uses_the_recovery_shell_without_redirecting_or_exposing_the_request(): void
    {
        $this->withoutVite();
        $path = '/email/verify/1/'.str_repeat('a', 40);

        $this->get($path, ['Accept-Language' => 'lt'])->assertForbidden()
            ->assertHeader('Content-Language', 'lt')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertSee('data-forbidden-page', false)
            ->assertSee('data-status="403"', false)->assertDontSee($path);
        $this->getJson($path)->assertForbidden()->assertDontSee('data-forbidden-page');
    }

    public function test_a_recovery_document_keeps_its_server_rendered_content_if_the_assets_are_absent(): void
    {
        $this->app->make(Vite::class)->useHotFile(storage_path('missing-recovery-fixture-hot'))
            ->useManifestFilename('missing-recovery-fixture-manifest.json');
        $this->get('/email/verify/1/'.str_repeat('a', 40))->assertForbidden()
            ->assertDontSee('data-forbidden-page')->assertSee('data-status="403"', false)
            ->assertSee('href="/help"', false);
        $this->get('/fixture-page-without-assets')->assertNotFound()
            ->assertSee('data-status="404"', false)->assertSee('href="/help"', false);
    }

    public function test_recovery_can_render_without_a_database_and_retry_only_a_safe_read(): void
    {
        Route::get('/fixture-render-failure', static fn () => abort(500, 'private-debug-content'));
        $connection = config('database.default');
        try {
            config(['database.default' => 'unavailable-for-recovery-test']);

            foreach (['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'] as $locale) {
                $response = $this->get('/fixture-render-failure?lang='.$locale, ['Accept-Language' => 'en']);
                $response->assertStatus(500)->assertHeader('Content-Language', $locale)
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertSee(__('runtime.error_page.titles.500', locale: $locale))
                    ->assertSee(__('runtime.error_page.descriptions.500', locale: $locale))
                    ->assertSee('href="" class="recovery-action recovery-primary"', false)
                    ->assertSee('href="/jobs"', false)->assertSee('href="/help"', false)
                    ->assertDontSee('private-debug-content')->assertDontSee('unavailable-for-recovery-test');
            }
            $this->head('/fixture-render-failure')->assertStatus(500)->assertContent('');
        } finally {
            config(['database.default' => $connection]);
        }
    }

    public function test_debug_json_keeps_the_existing_error_contract_without_a_trace(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/fixture-recovery', static fn () => throw new RuntimeException('SELECT secret_value FROM /internal/config.php'));
        $this->getJson('/api/v1/fixture-recovery')->assertStatus(500)->assertHeader('X-Error-Code', 'internal_error')
            ->assertJsonStructure(['message'])->assertDontSee('secret_value')->assertDontSee('"trace"', false);

        Route::get('/api/v1/fixture-503', static fn () => abort(503, 'Private maintenance directory', ['Retry-After' => '60']));
        $this->getJson('/api/v1/fixture-503')->assertStatus(503)->assertHeader('Retry-After', '60')
            ->assertDontSee('Private maintenance directory')->assertDontSee('"trace"', false);
    }
}
