<?php

namespace Tests\Feature;

use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebRoutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // public/hot and public/build belong to EnvKit's Vite; the shell must not depend on them.
        $this->withoutVite();
    }

    private function assertServesSpa(string $uri): void
    {
        $this->get($uri)
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertSee('<title>'.e(config('app.name')).'</title>', false);
    }

    public function test_spa_pages_are_served_by_the_catch_all_route(): void
    {
        foreach (['/', '/jobs', '/jobs/some-slug', '/login', '/register', '/profile', '/employer/dashboard', '/chat/12'] as $uri) {
            $this->assertServesSpa($uri);
        }
    }

    public function test_regression_spa_paths_that_merely_start_with_reserved_words_reach_the_spa(): void
    {
        foreach (['/updates', '/upload', '/apiary', '/api-docs', '/sanctums', '/storagex', '/up/more'] as $uri) {
            $this->assertServesSpa($uri);
        }
    }

    public function test_open_vacancy_has_search_metadata_without_indexing_private_pages(): void
    {
        $open = JobListing::factory()->create([
            'title' => 'Platform & infrastructure',
            'slug' => 'platform',
            'description' => '<p>Build and support a reliable hiring platform.</p>',
        ]);
        $draft = JobListing::factory()->create(['title' => 'Internal recruitment draft', 'is_draft' => true]);
        $closed = JobListing::factory()->create(['title' => 'Closed role', 'status' => 'closed']);
        $site = e(config('app.name'));

        $this->get("/jobs/{$open->slug}?source=listing")->assertOk()
            ->assertSee("<title>Platform &amp; infrastructure · $site</title>", false)
            ->assertSee('<meta name="description" content="Build and support a reliable hiring platform." />', false)
            ->assertSee('<link rel="canonical" href="'.url('/jobs/platform').'" />', false);
        foreach (["/jobs/{$draft->slug}", "/jobs/{$closed->slug}", '/employer/dashboard', '/candidate/profile', '/admin'] as $uri) {
            $this->get($uri)->assertOk()
                ->assertSee('<meta name="robots" content="noindex, follow" />', false)
                ->assertSee("<title>$site</title>", false);
        }
    }

    public function test_reserved_prefixes_are_not_served_by_the_spa(): void
    {
        $this->get('/api')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/api/does-not-exist')->assertNotFound()->assertJsonStructure(['message']);
        $this->getJson('/api/does-not-exist')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/sanctum')->assertNotFound();
        $this->get('/storage')->assertNotFound();
        // Laravel's own local-disk route answers /storage/... (403 without a signature), never the SPA.
        $storage = $this->get('/storage/resumes/missing.pdf');
        $this->assertContains($storage->getStatusCode(), [403, 404]);
        $this->assertStringNotContainsString('<div id="app"></div>', (string) $storage->getContent());

        $this->get('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');

        $health = $this->get('/up');
        $health->assertOk();
        $this->assertStringNotContainsString('<div id="app"></div>', $health->getContent());
    }
}
