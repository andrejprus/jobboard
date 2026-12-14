<?php

namespace Tests\Feature\Jobs;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Seo\SeoMetadata;
use App\Queries\Seo\PublishedLandingJobs;
use App\Queries\Seo\PublishedLandingMetrics;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Seo\PublicSeoPaths;
use App\Services\Seo\SitemapService;
use App\Support\PageAddress;
use Collator;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LpkDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/job-discovery/';

    private function install(): LpkDataset
    {
        $this->withoutVite();
        $dataset = LpkDataset::read(LpkDataset::locales());
        app(ImportLpkCatalog::class)->run($dataset);

        return $dataset;
    }

    private function entry(string $code): ReferenceEntry
    {
        return ReferenceEntry::query()->fromLpk()->where('code', $code)->sole();
    }

    private function listing(ReferenceEntry $branch, ?ReferenceEntry $occupation = null, array $attributes = []): JobListing
    {
        $listing = JobListing::factory()->published()->create([
            'category_id' => $branch->parent->native_id, 'title' => 'Application team lead', ...$attributes,
        ]);
        $listing->jobFormDetails()->create(['data' => array_filter([
            'subcategory_id' => $branch->id, 'profession_id' => $occupation?->id,
        ])]);

        return $listing;
    }

    public function test_lpk_navigation_keeps_two_levels_and_links_to_public_occupation_profiles(): void
    {
        $this->install();
        $category = $this->entry('technology');
        $branch = $this->entry('2512');
        $developer = $this->entry('251203');
        $job = $this->listing($branch, $developer);
        $catalog = app(ReferenceCatalog::class);
        $specialty = $catalog->write('positions', null, ['name' => $job->title, 'parent_id' => $developer->id]);
        $customRole = $catalog->write('professions', null, ['name' => 'Application team lead', 'parent_id' => $branch->id]);
        $categoryPath = '/job-categories/categories/'.$category->native_id;
        $branchPath = '/job-categories/subcategories/'.$branch->id;
        $professionPath = '/job-categories/professions/'.$developer->id;
        $filters = ['category_id' => $category->native_id, 'subcategory_id' => $branch->id];

        $loadedRoles = [];
        ReferenceEntry::retrieved(static function (ReferenceEntry $entry) use (&$loadedRoles): void {
            if ($entry->kind === 'professions') {
                $loadedRoles[$entry->id] = true;
            }
        });
        $this->getJson(self::API.'categories/'.$category->native_id, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonCount(1, 'data.children')->assertJsonPath('data.children.0.name', 'Programinės įrangos kūrėjai')
            ->assertJsonPath('data.children.0.kind', 'subcategories')->assertJsonPath('data.children.0.jobs_count', 1);
        self::assertSame([$developer->id], array_keys($loadedRoles));
        $this->getJson(self::API.'subcategories/'.$branch->id, ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.children_kind', null)->assertJsonCount(0, 'data.children')
            ->assertJsonCount(2, 'data.hierarchy')->assertJsonPath('data.hierarchy.0.name', 'IT, programming and data')
            ->assertJsonPath('data.hierarchy.1.name', 'Software developers')->assertJsonPath('data.filters', $filters)
            ->assertJsonPath('data.latest_jobs.0.id', $job->id)->assertJsonPath('data.latest_jobs.0.profession.code', '251203')
            ->assertJsonMissingPath('data.latest_jobs.0.profession.labels')->assertJsonMissingPath('data.hierarchy.1.labels');
        $this->getJson('/api/v1/public/jobs/'.$job->slug, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonCount(2, 'data.taxonomy')->assertJsonPath('data.taxonomy.1.name', 'Programinės įrangos kūrėjai');
        $this->getJson(self::API.'professions/'.$developer->id)->assertOk()->assertJsonPath('data.latest_jobs.0.id', $job->id)
            ->assertJsonCount(3, 'data.hierarchy')->assertJsonPath('data.filters.profession_id', $developer->id);
        $this->getJson(self::API.'professions/'.$customRole->id)->assertOk()->assertJsonPath('data.jobs_count', 0);
        $this->get('/job-categories/professions/'.$customRole->id)->assertOk()->assertSee('noindex');
        $this->get($professionPath.'?lang=lt')->assertOk()->assertHeader('Content-Language', 'lt')
            ->assertSee('Programinės įrangos kūrėjas')->assertSee('/jobs/'.$job->slug.'/_/lang/lt');
        $this->get('/job-categories/positions/'.$specialty->id)->assertNotFound()->assertSee('noindex');
        $this->get('/sitemaps/positions.xml')->assertNotFound();
        self::assertTrue(app(PublicSeoPaths::class)->targetExists($professionPath));

        $this->get($categoryPath.'?lang=lt')->assertOk()->assertSee($branchPath.'/_/lang/lt')->assertSee($professionPath.'/_/lang/lt');
        $response = $this->get($branchPath.'?lang=lt')->assertOk()->assertHeader('Content-Language', 'lt')
            ->assertSee('<title>Programinės įrangos kūrėjai, IT, programavimas ir duomenys', false)
            ->assertSee('rel="canonical" href="'.url($branchPath).'/_/lang/lt"', false)
            ->assertSee('hreflang="en" href="'.url($branchPath).'/_/lang/en"', false)
            ->assertSee($categoryPath.'/_/lang/lt')->assertSee(PageAddress::encode('/jobs?'.http_build_query($filters)))
            ->assertSee('/jobs/'.$job->slug.'/_/lang/lt')->assertSee($professionPath.'/_/lang/lt');
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $current = $document->querySelector('main .ui-breadcrumbs [aria-current="page"]');
        self::assertNotNull($current);
        self::assertSame('Programinės įrangos kūrėjai', trim($current->textContent));
        self::assertNotNull($current->querySelector('svg[aria-hidden="true"]'));
        $this->get($branchPath.'?lang=en')->assertOk()->assertSee('Software developers')
            ->assertSee('hreflang="lt" href="'.url($branchPath).'/_/lang/lt"', false);
        $this->get($branchPath.'?lang=en&page=2')->assertNotFound()->assertSee('noindex');
        $this->get($branchPath.'?lang=lt&q=test')->assertOk()->assertSee('noindex');

        $this->listing($this->entry('2519'));
        $catalog->write('subcategories', $branch->id, ['labels' => ['en' => 'Editing and development']]);
        $catalog->write('subcategories', $this->entry('2519')->id, ['labels' => ['en' => 'Editing and development']]);
        $this->listing($this->entry('2519'));
        $this->getJson(self::API.'categories/'.$category->native_id, ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonCount(2, 'data.children')->assertJsonPath('data.children.0.name', 'Editing and development')
            ->assertJsonPath('data.children.0.id', $branch->id)->assertJsonPath('data.children.1.jobs_count', 2);
    }

    public function test_legacy_profession_links_still_resolve_after_import_and_private_or_empty_nodes_are_not_indexed(): void
    {
        $references = app(ReferenceCatalog::class);
        $category = Category::factory()->create(['name' => 'Local design']);
        $root = $references->write('categories', $category->id, []);
        $sub = $references->write('subcategories', null, ['name' => 'Visual design', 'parent_id' => $root->registry_id]);
        $role = $references->write('professions', null, ['name' => 'Brand designer', 'parent_id' => $sub->id]);
        $legacy = JobListing::factory()->published()->for($category)->create(['title' => 'Senior brand designer']);
        $legacy->jobFormDetails()->create(['data' => ['subcategory_id' => (int) $sub->id]]);
        $legacyPath = '/job-categories/professions/'.$role->id;

        $this->install();
        $branch = $this->entry('0110');
        $officer = $this->entry('011001');
        $active = $this->listing($branch, $officer);
        $empty = $this->entry('2240');
        $hidden = $this->entry('2519');
        $this->listing($hidden, attributes: ['paused_at' => now()]);
        $this->listing($hidden, attributes: ['expires_at' => now()->subDay()]);
        $this->listing($hidden, attributes: ['published_at' => now()->addDay()]);
        $expired = $this->listing($hidden);
        $expired->jobFormDetails->update(['data' => [
            'subcategory_id' => $hidden->id, 'conditions' => ['application_deadline' => now()->subDay()->toAtomString()],
        ]]);
        $this->listing($hidden)->company->user->forceFill(['account_deleted_at' => now()])->save();
        $this->listing($hidden)->company->user->forceFill(['blocked_at' => now()])->save();
        $branchPath = '/job-categories/subcategories/'.$branch->id;
        $emptyPath = '/job-categories/subcategories/'.$empty->id;
        $hiddenPath = '/job-categories/subcategories/'.$hidden->id;
        $this->get($legacyPath.'?lang=en')->assertOk()->assertSee('Senior brand designer');
        $this->getJson(self::API.'professions/'.$role->id)->assertOk()->assertJsonPath('data.latest_jobs.0.id', $legacy->id);
        $this->getJson(self::API.'subcategories/'.$branch->id)->assertOk()
            ->assertJsonPath('data.latest_jobs.0.subcategory.code', '0110')->assertJsonPath('data.latest_jobs.0.profession.code', '011001');
        $this->get($emptyPath)->assertOk()->assertSee('noindex');
        $this->get($hiddenPath)->assertOk()->assertSee('noindex')->assertDontSee('Application team lead');
        $this->get('/sitemaps/professions.xml')->assertOk()->assertSee($legacyPath)->assertSee('/job-categories/professions/'.$officer->id.'/_/lang/en');
        $this->get('/sitemaps/subcategories.xml')->assertOk()->assertSee($branchPath.'/_/lang/lt')
            ->assertDontSee($emptyPath.'/_/')->assertDontSee($hiddenPath.'/_/');

        SeoMetadata::query()->create(['locale' => 'lt', 'path' => $branchPath, 'data' => ['robots' => 'noindex, follow']]);
        $this->get($branchPath.'?lang=lt')->assertOk()->assertSee('noindex');
        $this->get('/sitemaps/subcategories.xml')->assertOk()->assertSee($branchPath.'/_/lang/en')->assertDontSee($branchPath.'/_/lang/lt');
        $references->write('categories', $branch->parent->native_id, ['active' => false]);
        $this->getJson(self::API.'subcategories/'.$branch->id)->assertNotFound();
        $this->get($branchPath)->assertNotFound()->assertSee('noindex');
        $this->get('/sitemaps/subcategories.xml')->assertOk()->assertDontSee($branchPath.'?');
        $this->getJson('/api/v1/public/jobs/'.$active->slug)->assertOk()->assertJsonCount(0, 'data.taxonomy');
        $this->listing($empty);
        $this->getJson(self::API.'subcategories/'.$empty->id)->assertOk()
            ->assertJsonPath('data.children_kind', null)->assertJsonPath('data.jobs_count', 1)->assertJsonCount(0, 'data.children');
    }

    public function test_sorting_precedes_pagination_and_sitemap_queries_do_not_scale_with_the_number_of_lpk_nodes(): void
    {
        $catalog = $this->install();
        $roots = ReferenceEntry::query()->fromLpk()->where('kind', 'categories')->get()->keyBy('code');
        $branches = ReferenceEntry::query()->fromLpk()->where('kind', 'subcategories')->with('parent')->get()->groupBy('parent.code');
        $medical = $roots->get('medical');
        $expectedUrls = [];
        foreach ($roots as $root) {
            $children = $branches->get($root->code);
            foreach ($root->is($medical) ? $children : $children->take(1) as $child) {
                $this->listing($child);
                $expectedUrls[] = url('/job-categories/subcategories/'.$child->id).'/_/lang/en';
            }
        }
        $this->listing($this->entry('2240'));
        foreach (array_keys($catalog->rows['categories']['technology']['labels']) as $locale) {
            $collator = new Collator($locale);
            foreach (['categories' => 'categories', 'subcategories' => 'categories/'.$medical->native_id] as $kind => $endpoint) {
                $expected = array_values(array_filter($catalog->rows[$kind], static fn ($row) => $row['parent'] === null || $row['parent'] === 'medical'));
                usort($expected, static fn ($a, $b) => $collator->compare($a['labels'][$locale], $b['labels'][$locale]) ?: strcmp($a['code'], $b['code']));
                $rows = [];
                foreach ([1, 2] as $page) {
                    $response = $this->getJson(self::API.$endpoint.'?page='.$page, ['Accept-Language' => $locale])
                        ->assertOk()->assertHeader('Content-Language', $locale)->assertJsonPath('data.last_page', 2);
                    self::assertLessThan(26000, strlen($response->getContent()));
                    array_push($rows, ...$response->json('data.children'));
                }
                self::assertSame(array_column(array_column($expected, 'labels'), $locale), array_column($rows, 'name'), $locale.' '.$kind);
            }
        }
        $this->get('/job-categories/categories/'.$medical->native_id.'?lang=en&page=2')->assertOk()
            ->assertSee('rel="canonical" href="'.url('/job-categories/categories/'.$medical->native_id).'/_/lang/en/page/2"', false);
        DB::enableQueryLog();
        try {
            $entries = app(SitemapService::class)->section('subcategories');
            $queries = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $english = array_filter($entries, static fn (array $entry) => str_ends_with($entry['url'], '/_/lang/en'));
        self::assertEqualsCanonicalizing($expectedUrls, array_column($english, 'url'));
        self::assertLessThan(20, $queries);
    }

    public function test_landing_links_use_the_selected_occupation_even_when_the_job_title_differs_and_validate_its_branch(): void
    {
        $this->install();
        $branch = $this->entry('2512');
        $developer = $this->entry('251203');
        $this->listing($branch, $developer);
        $filters = ['category_id' => $branch->parent->native_id, 'subcategory_id' => $branch->id, 'profession_id' => $developer->id];
        $insights = app(PublishedLandingMetrics::class)->read('/jobs?category_id='.$filters['category_id'], 'lt');
        self::assertSame(1, $insights->activeCount);
        self::assertSame('Programinės įrangos kūrėjas', $insights->related['professions'][0]['title']);
        $path = $insights->related['professions'][0]['path'];
        self::assertStringStartsWith('/jobs?', $path);
        parse_str(parse_url($path, PHP_URL_QUERY), $actual);
        self::assertEquals($filters, $actual);

        self::assertTrue(PublishedLandingJobs::acceptsSearchPath('/jobs?profession_code=251203&subcategory_code=2512'));
        self::assertFalse(PublishedLandingJobs::acceptsSearchPath('/jobs?profession_code=251901&subcategory_code=2512'));
        self::assertFalse(PublishedLandingJobs::acceptsSearchPath('/jobs?subcategory_id='.$branch->id.'&profession_id='.$this->entry('251901')->id));
        self::assertFalse(PublishedLandingJobs::acceptsSearchPath('/jobs?profession_id='.$developer->id.'&category_id='.$this->entry('medical')->native_id));
    }
}
