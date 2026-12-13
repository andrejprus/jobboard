<?php

namespace Tests\Feature\Jobs;

use App\Models\Seo\SeoMetadata;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class EuropeanJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_directory_distinguishes_filtered_job_lists_from_official_search_sites_in_the_first_html(): void
    {
        $this->withoutVite();
        $response = $this->get('/jobs-in-europe?lang=ru')->assertOk()->assertHeader('Content-Language', 'ru');
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertSame('Работа в Европе', trim($page->querySelector('main h1')->textContent));
        $this->assertNotNull($page->querySelector('header .public-navigation'));
        $this->assertCount(2, $page->querySelectorAll('main .europe-section > h2'));
        $this->assertCount(6, $page->querySelectorAll('main .europe-country h3'));

        $portal = [];
        $external = [];
        foreach ($page->querySelectorAll('main .europe-actions a') as $link) {
            $href = $link->getAttribute('href');
            $this->assertNotNull($link->querySelector('svg > *'), $href);
            $this->assertNotEmpty(trim($link->textContent));
            if (parse_url($href, PHP_URL_PATH) === '/jobs') {
                parse_str(parse_url($href, PHP_URL_QUERY), $params);
                $this->assertSame('ru', $params['lang']);
                $portal[] = $params['country_code'];
            } else {
                $this->assertSame('https', parse_url($href, PHP_URL_SCHEME));
                $external[] = parse_url($href, PHP_URL_HOST);
            }
        }
        $this->assertEqualsCanonicalizing(['LT', 'LV', 'SE'], $portal);
        $this->assertEqualsCanonicalizing(['www.arbeitsagentur.de', 'www.make-it-in-germany.com', 'tyomarkkinatori.fi', 'europa.eu'], $external);

        $this->get('/jobs?lang=ru')->assertOk()->assertDontSee('class="europe-country"', false);
    }

    public function test_the_directory_has_its_own_canonical_and_reciprocal_translations_in_the_sitemap(): void
    {
        $this->withoutVite();
        $path = route('web.public.jobs-in-europe', absolute: false);
        $this->assertSame('/jobs-in-europe', $path);
        SeoMetadata::query()->create(['path' => $path, 'locale' => 'de', 'data' => ['robots' => 'noindex,follow'], 'version' => 1]);
        $sitemap = $this->get('/sitemaps/pages.xml')->assertOk()->assertDontSee($path.'?lang=de');
        foreach (['en' => 'lt', 'lt' => 'en'] as $lang => $alternate) {
            $canonical = config('app.url').$path.'?lang='.$lang;
            $sitemap->assertSee($canonical);
            $response = $this->get($path.'?lang='.$lang.'&utm_source=test')->assertOk()
                ->assertSee('CollectionPage')->assertDontSee('JobPosting');
            $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
            $this->assertSame($canonical, $page->querySelector('link[rel="canonical"]')->getAttribute('href'));
            $this->assertSame(config('app.url').$path.'?lang='.$alternate, $page->querySelector('link[hreflang="'.$alternate.'"]')->getAttribute('href'));
            $this->assertNull($page->querySelector('link[hreflang="de"]'));
        }
        $this->get($path.'?lang=de')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
    }
}
