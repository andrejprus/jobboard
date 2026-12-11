<?php

namespace Tests\Feature\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OfflineJobPageTest extends TestCase
{
    use RefreshDatabase;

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
