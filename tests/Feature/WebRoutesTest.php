<?php

namespace Tests\Feature;

use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebRoutesTest extends TestCase
{
    use RefreshDatabase;

    private const string SPA_MOUNT = '<div id="app"';

    protected function setUp(): void
    {
        parent::setUp();

        // public/hot and public/build belong to EnvKit's Vite; the shell must not depend on them.
        $this->withoutVite();
    }

    private function assertServesSpa(string $uri): void
    {
        $site = e(config('app.name'));
        $title = $uri === '/register' ? "Create your $site account" : "Sign in to $site";
        $this->get($uri, ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertSee(self::SPA_MOUNT, false)
            ->assertSee("<title>$title</title>", false);
    }

    public function test_routes_have_unique_names_and_keep_legacy_links_and_canonical_queries(): void
    {
        $routes = app('router')->getRoutes()->getRoutes();
        $names = [];
        foreach ($routes as $route) {
            $name = $route->getName();
            $this->assertNotEmpty($name, $route->uri());
            $this->assertArrayNotHasKey($name, $names);
            $names[$name] = true;
        }

        $this->assertSame('/api/jobs/42/apply', route('legacy.applications.store', ['id' => 42], absolute: false));
        $this->assertSame('/job-categories/categories/42?lang=lt&page=2', route('web.discovery.taxonomy', [
            'kind' => 'categories', 'entry' => 42, 'lang' => 'lt', 'page' => 2,
        ], absolute: false));
        $this->assertSame('/login?redirect=%2Fjobs%2Fdeveloper%3Faction%3Dapply', route('web.workspace', [
            'cabinet' => 'login', 'redirect' => route('web.jobs.show', ['slug' => 'developer', 'action' => 'apply'], absolute: false),
        ], absolute: false));
    }

    public function test_known_spa_pages_keep_their_normal_entry_points(): void
    {
        foreach (['/login', '/register', '/profile', '/employer/dashboard', '/chat/12'] as $uri) {
            $this->assertServesSpa($uri);
        }
        foreach (['/', '/jobs'] as $uri) {
            $this->get($uri)->assertOk()->assertSee(self::SPA_MOUNT, false)
                ->assertSee('id="public-page-content"', false);
        }
    }

    public function test_unknown_paths_that_merely_start_with_reserved_words_return_a_public_404(): void
    {
        foreach (['/updates', '/upload', '/apiary', '/api-docs', '/sanctums', '/storagex', '/up/more'] as $uri) {
            $this->get($uri)->assertNotFound()->assertSee('id="http-error"', false);
        }
    }

    public function test_open_vacancy_has_search_metadata_without_indexing_private_pages(): void
    {
        $open = JobListing::factory()->create([
            'title' => 'Platform & infrastructure',
            'slug' => 'platform',
            'description' => '<p>Build and support a reliable hiring platform.</p>',
        ]);
        $closed = JobListing::factory()->create(['title' => 'Closed role', 'status' => 'closed']);
        $site = e(config('app.name'));

        $this->get("/jobs/{$open->slug}?source=listing")->assertOk()
            ->assertSee('<title>Platform &amp; infrastructure — '.e($open->company->name)." · $site</title>", false)
            ->assertSee('<meta name="description" content="Build and support a reliable hiring platform." />', false)
            ->assertSee('<link rel="canonical" href="'.url('/jobs/platform').'" />', false);
        $this->get("/jobs/{$closed->slug}")->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertSee('<title>Closed role — '.e($closed->company->name)." · $site</title>", false)
            ->assertDontSee('application/ld+json');
        foreach (['/employer/dashboard', '/candidate/profile', '/admin'] as $uri) {
            $this->get($uri)->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee("<title>Sign in to $site</title>", false);
        }
    }

    public function test_unavailable_vacancy_urls_return_a_404_with_the_recovery_page(): void
    {
        $draft = JobListing::factory()->draft()->create();
        $expired = JobListing::factory()->published()->create(['expires_at' => now()->subDay()]);
        $hidden = JobListing::factory()->published()->create(['moderation_status' => 'hidden']);
        $paused = JobListing::factory()->published()->create(['paused_at' => now()]);
        $archived = JobListing::factory()->published()->create(['archived_at' => now()]);

        foreach (['missing-role', $draft->slug, $expired->slug, $hidden->slug, $paused->slug, $archived->slug] as $slug) {
            $this->get('/jobs/'.$slug)->assertNotFound()->assertSee('id="http-error"', false)
                ->assertHeader('X-Robots-Tag', 'noindex, follow')
                ->assertDontSee('rel="canonical"', false)->assertDontSee('application/ld+json', false);
        }
    }

    public function test_job_posting_markup_uses_visible_locations_and_earliest_deadline(): void
    {
        $this->freezeTime();
        $deadline = now()->addDay()->toIso8601String();
        $job = JobListing::factory()->published()->create([
            'title' => 'Platform engineer', 'description' => "Build a reliable platform.\nSupport the engineering team.",
            'expires_at' => now()->addDays(2),
        ]);
        $details = $job->jobFormDetails()->create(['data' => [
            'work_format' => 'hybrid',
            'location' => ['country' => 'LT', 'city_name' => 'Vilnius', 'address' => 'Central office', 'latitude' => 54.6872],
            'additional_locations' => [['country' => 'LV', 'city_name' => 'Rīga', 'address' => 'Private internal address']],
            'contact' => ['visibility' => 'internal', 'email' => 'private-office@example.test'],
            'conditions' => ['application_deadline' => $deadline],
        ]]);
        $path = '/jobs/'.$job->slug;
        $page = $this->get($path.'?source=listing')->assertOk()
            ->assertDontSee('private-office@example.test')->assertDontSee('Private internal address');
        $data = $this->jobPosting($page->getContent());
        $this->assertSame('JobPosting', $data['@type']);
        $this->assertSame(url($path), $data['url']);
        $this->assertSame('Platform engineer', $data['title']);
        $this->assertSame($job->company->name, $data['hiringOrganization']['name']);
        $this->assertSame($job->published_at->toAtomString(), $data['datePosted']);
        $this->assertSame(now()->addDay()->getTimestamp(), strtotime($data['validThrough']));
        $this->assertSame(['LT', 'LV'], array_column(array_column($data['jobLocation'], 'address'), 'addressCountry'));
        $this->assertSame(['Vilnius', 'Rīga'], array_column(array_column($data['jobLocation'], 'address'), 'addressLocality'));
        $this->assertSame('Central office', $data['jobLocation'][0]['address']['streetAddress']);
        $this->assertArrayNotHasKey('geo', $data['jobLocation'][0]);
        $this->assertArrayNotHasKey('jobLocationType', $data);
        $this->assertStringContainsString('Support the engineering team.', $data['description']);

        $details->update(['data' => [...$details->data, 'work_format' => 'remote', 'location' => ['remote_countries' => ['LT', 'LV']]]]);
        $remote = $this->jobPosting($this->get($path)->assertOk()->getContent());
        $this->assertSame('TELECOMMUTE', $remote['jobLocationType']);
        $this->assertSame(['LT', 'LV'], array_column($remote['applicantLocationRequirements'], 'identifier'));

        $details->update(['data' => [...$details->data, 'location' => ['remote_countries' => ['XX']]]]);
        $this->get($path)->assertOk()->assertDontSee('application/ld+json');
        $details->update(['data' => [...$details->data, 'location' => ['remote_countries' => ['LT']]]]);

        $this->travel(25)->hours();
        $this->get($path)->assertOk()->assertDontSee('application/ld+json');
        $job->update(['status' => 'closed']);
        $this->get($path)->assertOk()->assertDontSee('application/ld+json');
    }

    private function jobPosting(string $html): array
    {
        $match = preg_match('~<script type="application/ld\+json">\s*(.*?)\s*</script>~s', $html, $parts);
        $this->assertSame(1, $match);

        return json_decode($parts[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_sitemap_indexes_the_public_site_and_bounded_shards_of_available_vacancies(): void
    {
        $open = JobListing::factory()->published()->create(['id' => 999, 'slug' => 'public-role']);
        $anotherShard = JobListing::factory()->published()->create(['id' => 2001, 'slug' => 'second-role']);
        JobListing::factory()->draft()->create(['slug' => 'private-vacancy']);
        JobListing::factory()->published()->create(['slug' => 'hidden-vacancy', 'moderation_status' => 'hidden']);
        JobListing::factory()->published()->create(['slug' => 'expired-vacancy', 'expires_at' => now()->subDay()]);
        JobListing::factory()->published()->create(['slug' => 'closed-vacancy', 'status' => 'closed']);

        $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Sitemap: '.url('/sitemap.xml'), false);

        $index = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $sitemaps = simplexml_load_string($index->getContent());
        $this->assertSame('sitemapindex', $sitemaps->getName());
        $shards = array_map(fn (\SimpleXMLElement $entry) => (string) $entry->loc, iterator_to_array($sitemaps->sitemap, false));
        $this->assertContains(url('/sitemaps/pages.xml'), $shards);
        $this->assertSame([url('/sitemap-jobs-1.xml'), url('/sitemap-jobs-2001.xml')],
            array_values(array_filter($shards, static fn (string $url): bool => str_contains($url, '/sitemap-jobs-'))));

        $pages = simplexml_load_string($this->get('/sitemap-pages.xml')->assertOk()->getContent());
        $this->assertSame('urlset', $pages->getName());
        $urls = array_map(fn (\SimpleXMLElement $entry) => (string) $entry->loc, iterator_to_array($pages->url, false));
        $this->assertContains(url('/jobs/_/lang/en'), $urls);
        $this->assertNotContains(url('/jobs').'?lang=en', $urls);

        $this->get('/sitemap-jobs-1.xml')->assertOk()->assertSee(url('/jobs/'.$open->slug), false)->assertDontSee($anotherShard->slug);
        $this->get('/sitemap-jobs-2001.xml')->assertOk()->assertSee(url('/jobs/'.$anotherShard->slug), false)
            ->assertDontSee('private-vacancy')->assertDontSee('hidden-vacancy')->assertDontSee('expired-vacancy')->assertDontSee('closed-vacancy');
        $this->get('/sitemap-jobs-1001.xml')->assertNotFound();
        $this->get('/sitemap-jobs-2.xml')->assertNotFound();
        $this->get('/sitemap-jobs-unknown.xml')->assertNotFound();
    }

    public function test_reserved_prefixes_are_not_served_by_the_spa(): void
    {
        $this->get('/api')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/api/does-not-exist')->assertNotFound()->assertJsonStructure(['message']);
        $this->getJson('/api/does-not-exist')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/sanctum')->assertNotFound();
        $this->get('/storage')->assertNotFound();
        // Laravel's local-disk route renders an HTTP error instead of serving a public page.
        $storage = $this->get('/storage/resumes/missing.pdf');
        $this->assertContains($storage->getStatusCode(), [403, 404]);
        $storage->assertSee('id="http-error" data-status="'.$storage->getStatusCode().'"', false);

        $this->get('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');

        $health = $this->get('/up');
        $health->assertOk();
        $this->assertStringNotContainsString(self::SPA_MOUNT, $health->getContent());
    }
}
