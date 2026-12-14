<?php

namespace Tests\Feature\Seo;

use App\Actions\Companies\UpdateCompany;
use App\Models\Companies\Company;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Seo\SeoLandingPage;
use App\Models\Seo\SeoMetadata;
use App\Models\Skills\Skill;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Seo\SeoAuditService;
use App\Support\PageAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SeoPlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_uses_the_portal_name_in_social_metadata_and_structured_data(): void
    {
        $this->withoutVite();
        config(['app.name' => 'Élan & Work']);
        $response = $this->get('/?lang=en')->assertOk()
            ->assertSee('<meta property="og:site_name" content="Élan &amp; Work"', false);
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        $graph = collect($matches[1])->flatMap(static fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR)['@graph'] ?? []);
        $this->assertSame('Élan & Work', $graph->firstWhere('@type', 'Organization')['name']);
        $this->assertSame('Élan & Work', $graph->firstWhere('@type', 'WebSite')['name']);
    }

    public function test_seo_pagination_is_self_canonical_and_search_filters_are_excluded(): void
    {
        $this->withoutVite();
        JobListing::factory()->published()->count(11)->for(Company::factory())->create();
        $canonical = '<link rel="canonical" href="'.config('app.url').'/jobs/_/lang/en/page/2" />';
        $this->get('/jobs?lang=en&page=2&utm_source=campaign')
            ->assertOk()->assertSee($canonical, false)->assertSee('rel="prev" href="/jobs/_/lang/en"', false)
            ->assertSee('hreflang="lt"', false)->assertDontSee('utm_source');
        $this->get('/jobs?page=3')->assertNotFound();
        $this->get('/jobs?page=-2')->assertNotFound();
        $this->get('/jobs?work_mode=remote')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertDontSee('rel="canonical"', false);
    }

    public function test_hreflang_excludes_a_noindex_locale_and_has_real_reciprocal_urls(): void
    {
        $this->withoutVite();
        SeoMetadata::query()->create(['path' => '/about', 'locale' => 'de', 'data' => ['robots' => 'noindex,follow'], 'version' => 1]);
        $en = $this->get('/about?lang=en', ['User-Agent' => 'Googlebot'])->assertOk()
            ->assertSee('id="public-page-content"', false)->assertSee('AboutPage')->assertSee('twitter:card')
            ->assertSee('/pwa/jobboard-share.png')->assertDontSee('hreflang="de"', false);
        $this->assertStringContainsString(config('app.url').'/about/_/lang/lt', $en->getContent());
        $this->get('/about?lang=lt')->assertOk()->assertSee('hreflang="en"', false)->assertDontSee('hreflang="de"', false);
        $this->get('/about?lang=de')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('/sitemaps/pages.xml')->assertOk()->assertDontSee('/about/_/lang/de')->assertSee('/about/_/lang/lt');
    }

    public function test_seo_landing_uses_approved_content_and_real_matching_jobs(): void
    {
        $this->withoutVite();
        $remote = JobListing::factory()->published()->create(['title' => 'Remote engineering vacancy']);
        $remote->jobFormDetails()->create(['data' => ['work_format' => 'remote', 'location' => ['remote_countries' => ['LT']]]]);
        $office = JobListing::factory()->published()->create(['title' => 'Onsite engineering vacancy']);
        $office->jobFormDetails()->create(['data' => ['work_format' => 'onsite']]);
        $publicCopy = [
            'title' => 'Browse approved remote vacancies', 'summary' => 'Read the terms of actual remote positions.',
            'body' => 'Review job location eligibility before applying.', 'search_path' => '/jobs?work_mode=remote',
        ];
        $landing = new SeoLandingPage(['locale' => 'en', 'slug' => 'remote-engineering', ...$publicCopy, 'title' => 'Unpublished replacement',
            'approved' => false, 'indexable' => true, 'published_at' => now(), 'version' => 2]);
        $landing->forceFill(['published_data' => $publicCopy, 'published_indexable' => true])->save();
        $path = '/landing/remote-engineering?lang=en';
        $this->get($path)->assertOk()->assertSee($publicCopy['title'])->assertSee($remote->title)->assertSee('ItemList')
            ->assertDontSee($office->title)->assertDontSee('Unpublished replacement')->assertDontSee('hreflang="lt"', false);
        $this->get('/sitemaps/landing-pages.xml')->assertOk()->assertSee(PageAddress::encode($path));
        $this->get('/landing/remote-engineering?lang=lt')->assertNotFound();
        $remote->update(['status' => 'closed']);
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')->assertDontSee($remote->title);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/sitemaps/landing-pages.xml');
    }

    public function test_seo_company_slug_updates_preserve_one_hop_redirects_and_canonical_map(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create(['slug' => 'original-brand', 'description' => 'An engineering office serving local businesses.']);
        $this->get('/companies/original-brand')->assertOk();
        $updated = app(UpdateCompany::class)($company, ['name' => 'Updated brand']);
        $current = app(UpdateCompany::class)($updated, ['name' => 'Current brand']);
        $target = '/companies/'.$current->slug;
        $this->get('/companies/original-brand?lang=lt')->assertStatus(301)->assertHeader('Location', $target.'/_/lang/lt');
        $this->get('/companies/'.$updated->slug)->assertStatus(301)->assertHeader('Location', $target);
        $this->get($target)->assertOk()->assertSee('rel="canonical"', false);
        $this->get('/sitemaps/companies-1.xml')->assertOk()->assertSee($target)->assertDontSee('/companies/original-brand');
    }

    public function test_sitemap_audit_reads_real_http_responses_and_catches_bad_markup(): void
    {
        $this->withoutVite();
        $job = JobListing::factory()->published()->create(['title' => 'Audited field engineer', 'country' => 'LT', 'city' => 'Vilnius']);
        SeoMetadata::query()->create(['path' => '/companies/'.$job->company->slug, 'locale' => 'en',
            'data' => ['sitemap_enabled' => false], 'version' => 1]);
        $audit = app(SeoAuditService::class)->audit(240);
        $this->assertGreaterThan(1, $audit['sitemaps']);
        $this->assertSame(1, $audit['job_postings']);
        $this->assertSame(0, $audit['uninspected_sitemap_urls']);
        $this->assertSame([], $audit['findings']);
    }

    public function test_published_editorial_content_has_real_alternates_and_articles_sitemap(): void
    {
        $this->withoutVite();
        $this->get('/blog?lang=en')->assertNotFound();
        foreach (['en' => 'Prepare for a technical interview', 'lt' => 'Pasiruoškite techniniam pokalbiui', 'fr' => 'Brouillon'] as $locale => $title) {
            $record = new EditorialPublication;
            $record->forceFill(['slug' => 'blog-technical-interview', 'locale' => $locale, 'title' => $title,
                'body' => 'Review the published role and explain one concrete project.', 'published_at' => $locale === 'fr' ? null : now()])->save();
        }
        $this->get('/blog?lang=en')->assertOk()->assertSee('CollectionPage')->assertSee('href="/blog/technical-interview/_/lang/en"', false);
        $this->get('/blog/technical-interview?lang=en')->assertOk()->assertSee('BlogPosting')
            ->assertSee('hreflang="lt"', false)->assertDontSee('hreflang="fr"', false);
        $this->get('/blog/technical-interview?lang=fr')->assertNotFound()->assertDontSee('Brouillon');
        $this->get('/sitemaps/articles.xml')->assertOk()->assertSee('/blog/technical-interview/_/lang/lt')
            ->assertDontSee('/blog/technical-interview/_/lang/fr');
    }

    public function test_specialization_pages_and_sitemap_prefer_verified_ids_to_a_free_form_job_title(): void
    {
        $this->withoutVite();
        $references = app(ReferenceCatalog::class);
        $category = $references->write('categories', null, ['name' => 'Electrical engineering']);
        $group = $references->write('subcategories', null, ['name' => 'Power systems', 'parent_id' => $category->registry_id]);
        $role = $references->write('professions', null, ['name' => 'Power engineer', 'parent_id' => $group->id]);
        $first = $references->write('positions', null, ['name' => 'Solar engineer', 'parent_id' => $role->id]);
        $other = $references->write('positions', null, ['name' => 'Wind engineer', 'parent_id' => $role->id]);
        $job = JobListing::factory()->published()->create(['title' => 'Wind engineer', 'category_id' => $category->id]);
        $form = $job->jobFormDetails()->create(['data' => [
            'subcategory_id' => $group->id, 'profession_id' => $role->id, 'specialization_id' => $first->id,
        ]]);
        $path = '/job-categories/positions/'.$first->id;
        $different = '/job-categories/positions/'.$other->id;
        $this->get($path.'?lang=en')->assertOk()->assertSee($job->title);
        $this->get($different)->assertNotFound();
        $this->get('/sitemaps/positions.xml')->assertOk()->assertSee($path)->assertDontSee($different);
        $form->update(['data' => [...$form->data, 'profession_id' => null]]);
        $this->get($path)->assertNotFound();
        $form->update(['data' => [...$form->data, 'profession_id' => $role->id]]);
        $job->update(['expires_at' => now()->subMinute()]);
        $this->get($path)->assertNotFound();
        $this->get('/sitemaps/positions.xml')->assertNotFound()->assertDontSee($path)->assertDontSee($different);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/sitemaps/positions.xml');
    }

    public function test_seo_reference_pages_require_real_jobs_and_material_for_skills(): void
    {
        $this->withoutVite();
        $references = app(ReferenceCatalog::class);
        $category = Category::factory()->create(['name' => 'Energy services']);
        $registry = $references->write('categories', $category->id, ['active' => true]);
        $profession = $references->write('professions', null, ['name' => 'Energy Engineer', 'parent_id' => $registry->registry_id]);
        $position = $references->write('positions', null, ['name' => 'Solar Energy Engineer', 'parent_id' => $profession->id]);
        $skill = Skill::factory()->create(['name' => 'Energy modeling']);
        $references->write('skills', $skill->id, ['description' => 'Analyze building energy consumption and model alternatives.']);
        $positionPath = '/job-categories/positions/'.$position->id;
        $skillPath = '/job-categories/skills/'.$skill->id;
        $this->get($positionPath)->assertNotFound();
        $this->get($skillPath)->assertNotFound();
        $job = JobListing::factory()->published()->for($category)->create(['title' => 'Solar Energy Engineer']);
        $job->skills()->attach($skill->id);
        $response = $this->get($positionPath.'?lang=en')->assertOk()->assertSee($job->title);
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        $graph = collect($matches[1])->flatMap(static fn (string $json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR)['@graph'] ?? []);
        $breadcrumbs = $graph->firstWhere('@type', 'BreadcrumbList')['itemListElement'];
        $this->assertSame(__('seo.pages.home_link', locale: 'en'), $breadcrumbs[0]['name']);
        $this->get($skillPath.'?lang=en')->assertOk()->assertSee($job->title)->assertSee('Analyze building energy');
        $this->get('/sitemaps/skills.xml')->assertOk()->assertSee($skillPath);
        $this->get('/sitemaps/positions.xml')->assertOk()->assertSee($positionPath);
    }
}
