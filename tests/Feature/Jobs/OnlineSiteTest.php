<?php

namespace Tests\Feature\Jobs;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OnlineSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_uses_the_configured_name_and_keeps_stable_installation_urls(): void
    {
        config(['app.name' => 'Élan & Partners']);
        $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertHeaderMissing('Set-Cookie')->assertJsonPath('name', 'Élan & Partners')
            ->assertJsonPath('short_name', 'Élan & Partners')->assertJsonPath('start_url', '/')
            ->assertJsonPath('id', '/')->assertJsonPath('scope', '/')->assertJsonPath('display', 'standalone')
            ->assertJsonPath('icons.2.purpose', 'maskable');
    }

    public function test_jobs_require_a_live_page_and_old_fallback_urls_are_gone(): void
    {
        $this->get('/jobs')->assertOk()->assertDontSee('pwa-connection-url', false)
            ->assertDontSee('/pwa/jobs', false)->assertDontSee('/pwa/offline', false);

        foreach (['/pwa/jobs', '/pwa/offline'] as $url) {
            $this->get($url)->assertNotFound()->assertHeaderMissing('X-JobBoard-Pwa')
                ->assertHeaderMissing('X-JobBoard-Snapshot-Expiry');
            $this->head($url)->assertNotFound();
        }
    }
}
