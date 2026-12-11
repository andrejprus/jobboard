<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OfflineJobPageTest extends TestCase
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

    public function test_shell_provides_the_named_offline_probe_for_the_browser(): void
    {
        $url = route('web.pwa.offline', absolute: false);
        $this->get('/')->assertOk()->assertSee('<meta name="pwa-connection-url" content="'.$url.'"', false);
        $this->head($url)->assertOk()->assertHeader('X-JobBoard-Pwa', 'offline-v1');
    }

    public function test_offline_job_page_projects_only_published_public_information(): void
    {
        $company = $this->employer()->company;
        $published = JobListing::factory()->for($company)->create([
            'title' => 'Public <em>job</em>',
            'description' => 'Full public description kept out of the offline view.',
        ]);
        JobListing::factory()->for($company)->create([
            'title' => 'Unpublished job',
            'status' => JobStatus::Closed,
        ]);

        $this->get('/pwa/jobs', ['Accept-Language' => 'en'])
            ->assertOk()->assertHeader('X-JobBoard-Pwa', 'jobs-v1')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeaderMissing('Set-Cookie')
            ->assertSee($published->slug)->assertSee('Public <em>job</em>')
            ->assertDontSee('Full public description')->assertDontSee('Unpublished job');
    }

    public function test_offline_job_page_signals_caching_only_to_credentialless_readers(): void
    {
        $this->get('/pwa/offline')->assertOk()->assertHeader('X-JobBoard-Pwa', 'offline-v1');
        foreach (['Cookie' => 'other=abc', 'Authorization' => 'Bearer unused'] as $name => $value) {
            $response = $this->get('/pwa/jobs', [$name => $value])->assertOk()->assertHeaderMissing('X-JobBoard-Pwa');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }
}
