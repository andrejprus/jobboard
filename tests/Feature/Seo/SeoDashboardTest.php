<?php

namespace Tests\Feature\Seo;

use App\Enums\Identity\AdminLevel;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Seo\SeoAuditReportStore;
use App\Services\Seo\SeoAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SeoDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_uses_saved_real_observations_and_requires_management_permission(): void
    {
        $this->withoutVite();
        $this->getJson('/api/v1/admin/seo/dashboard')->assertUnauthorized();
        $this->actingAs(User::factory()->admin(AdminLevel::Moderator)->create())
            ->getJson('/api/v1/admin/seo/dashboard')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/v1/admin/seo/dashboard')->assertOk()->assertJsonPath('data.audit', null)
            ->assertJsonPath('data.queue.pending', 0)->assertJsonPath('data.queue.failed', 0);

        $this->app['auth']->forgetGuards();
        JobListing::factory()->published()->create(['title' => 'Electrical technician', 'country' => 'LT', 'city' => 'Vilnius']);
        JobListing::factory()->published()->create(['published_at' => null]);
        $blocked = JobListing::factory()->published()->create();
        $blocked->company->user->forceFill(['blocked_at' => now()])->save();
        $this->get('/jobs/'.$blocked->slug.'?lang=en')->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertDontSee('"@type":"JobPosting"', false);
        $this->get('/sitemap-jobs-1.xml')->assertOk()->assertDontSee($blocked->slug);
        app(SeoAuditService::class)->audit(240, store: true);

        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/v1/admin/seo/dashboard')->assertOk()
            ->assertJsonPath('data.audit.metrics.active_jobs', 2)
            ->assertJsonPath('data.audit.metrics.jobs_without_publication_date', 1)
            ->assertJsonPath('data.audit.metrics.job_postings', 1)
            ->assertJsonPath('data.audit.metrics.uninspected_sitemap_urls', 0);
    }

    public function test_findings_can_be_filtered_and_a_clean_run_replaces_them(): void
    {
        $reports = app(SeoAuditReportStore::class);
        $reports->store(now(), ['sitemap_urls' => 3], [
            ['check' => 'canonical', 'path' => '/jobs', 'context' => ['count' => 0]],
            ['check' => 'broken_link', 'path' => '/companies', 'context' => ['target' => '/jobs/old']],
        ]);
        $reports->store(now()->subMinute(), ['sitemap_urls' => 0], []);

        $this->actingAs(User::factory()->admin()->create())
            ->getJson('/api/v1/admin/seo/dashboard')->assertOk()->assertJsonPath('data.audit.metrics.sitemap_urls', 3)
            ->assertJsonPath('data.audit.issues.canonical', 1)->assertJsonPath('data.audit.issues.broken_link', 1);
        $this->getJson('/api/v1/admin/seo/audit?check=broken_link')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.path', '/companies');
        $this->getJson('/api/v1/admin/seo/audit?check=invalid')->assertUnprocessable();

        $reports->store(now()->addSecond(), ['sitemap_urls' => 4], []);
        $this->getJson('/api/v1/admin/seo/dashboard')->assertOk()->assertJsonPath('data.audit.metrics.sitemap_urls', 4)
            ->assertJsonPath('data.audit.issues.broken_link', 0);
        $this->getJson('/api/v1/admin/seo/audit?check=broken_link')->assertOk()->assertJsonCount(0, 'data');
    }
}
