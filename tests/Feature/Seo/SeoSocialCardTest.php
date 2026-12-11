<?php

namespace Tests\Feature\Seo;

use App\Models\Companies\Company;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Seo\SeoMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class SeoSocialCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::preventStrayRequests();
        config(['seo-social.enabled' => true]);
    }

    public function test_card_uses_public_salary_and_revalidates_current_content_before_serving_a_cached_png(): void
    {
        $this->requireRasterizer();
        $this->freezeTime();
        $job = JobListing::factory()->published()->create([
            'title' => 'Vyresnysis statybų inžinierius',
            'country' => 'LT',
            'city' => 'Vilnius',
            'expires_at' => now()->addHour(),
        ]);
        $details = $job->jobFormDetails()->create(['data' => [
            'location' => ['country' => 'LT', 'city_name' => 'Vilnius', 'address' => 'Fixture Street 27'],
            'salary' => ['visible' => true, 'min' => '2700', 'max' => '3200', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross'],
        ]]);
        $page = '/jobs/'.$job->slug.'?lang=lt';
        $first = $this->get($page)->assertOk()->assertSee('2700–3200 EUR');
        $this->assertSame(1, preg_match('~<meta property="og:image:alt" content="([^"]+)"~', $first->getContent(), $alt));
        $this->assertStringContainsString('Vyresnysis statybų inžinierius', $alt[1]);
        $this->assertStringContainsString('2700–3200 EUR', $alt[1]);
        $this->assertStringNotContainsString('Fixture Street', $alt[1]);
        $image = $this->image($first);
        $query = (string) parse_url($image, PHP_URL_QUERY);
        parse_str($query, $parameters);
        $this->assertSame(['path', 'lang', 'signature'], array_keys($parameters));
        $this->assertSame('lt', $parameters['lang']);
        $fingerprint = basename((string) parse_url($image, PHP_URL_PATH), '.png');
        $cacheKey = 'seo.social.source.'.hash('sha256', $parameters['path']."\n".$parameters['lang']);
        $this->assertFalse(Cache::has($cacheKey));
        $this->head($image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertFalse(Cache::has($cacheKey));
        $png = $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeaderMissing('Set-Cookie');
        $this->assertSame([1200, 630, IMAGETYPE_PNG], array_slice(getimagesizefromstring($png->getContent()), 0, 3));
        $this->assertSame($fingerprint, Cache::get($cacheKey)['fingerprint']);
        $this->assertStringContainsString('must-revalidate', $png->headers->get('Cache-Control'));
        $etag = $png->headers->get('ETag');
        $this->get($image, ['If-None-Match' => $etag])->assertStatus(304);
        $this->assertSame($image, $this->image($this->get($page)));

        $details->update(['data' => array_replace($details->data, ['salary' => ['visible' => false, 'min' => '2700', 'max' => '3200']])]);
        $hidden = $this->get($page)->assertDontSee('2700–3200 EUR');
        $revised = $this->image($hidden);
        $this->assertNotSame($image, $revised);
        $expired = $this->get($image, ['If-None-Match' => $etag])->assertNotFound();
        $this->assertStringContainsString('no-store', $expired->headers->get('Cache-Control'));
        $this->assertFalse(Cache::has($cacheKey));
        $next = $this->get($revised)->assertOk();
        $this->assertNotSame($png->getContent(), $next->getContent());
        $this->get($image)->assertNotFound();
        $this->assertSame(basename((string) parse_url($revised, PHP_URL_PATH), '.png'), Cache::get($cacheKey)['fingerprint']);

        $this->travel(2)->hours();
        $this->get($revised, ['If-None-Match' => $next->headers->get('ETag')])->assertNotFound();
        $this->assertFalse(Cache::has($cacheKey));
        $this->get($page)->assertHeader('X-Robots-Tag', 'noindex, follow')->assertDontSee('/seo/social/');
    }

    public function test_company_category_and_geography_cards_use_current_canonical_result_and_locale(): void
    {
        $this->requireRasterizer();
        $company = Company::factory()->create(['name' => 'Lietuvos energetika', 'description' => 'Engineering services in Vilnius.']);
        $category = Category::factory()->create();
        $job = JobListing::factory()->for($category)->for($company)->published()->create(['country' => 'LT', 'city' => 'Vilnius']);
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $paths = ["/companies/{$company->slug}", "/job-categories/categories/{$category->id}", "/job-locations/countries/{$country->id}"];
        $cards = [];
        foreach ($paths as $path) {
            $en = $this->image($this->get($path.'?lang=en')->assertOk());
            $lt = $this->image($this->get($path.'?lang=lt')->assertOk());
            $this->assertNotSame($en, $lt, $path.' returned '.$en);
            $this->get($en)->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->get($lt)->assertOk()->assertHeader('Content-Type', 'image/png');
            $cards[] = $lt;
        }

        $job->update(['status' => 'closed']);
        $this->get($cards[0])->assertOk();
        $this->get($cards[1])->assertNotFound();
        $this->get($cards[2])->assertNotFound();
        $this->get(str_replace('lang=lt', 'lang=ru', $cards[0]))->assertNotFound();
        $this->get(str_replace('lang=lt', 'lang[]=lt', $cards[0]))->assertNotFound();
        $this->get(str_replace(rawurlencode($paths[0]), rawurlencode('/candidates/1'), $cards[0]))->assertNotFound();
    }

    public function test_explicit_social_images_take_precedence_and_no_rasterizer_uses_the_local_fallback(): void
    {
        $job = JobListing::factory()->published()->create(['country' => 'LT', 'city' => 'Vilnius']);
        $path = '/jobs/'.$job->slug;
        SeoMetadata::query()->create([
            'path' => $path, 'locale' => 'en', 'data' => ['og_image_path' => '/pwa/icon-512.png', 'twitter_image' => '/pwa/icon-192.png'], 'version' => 1,
        ]);
        $page = $this->get($path.'?lang=en')->assertOk()->assertDontSee('/seo/social/');
        $this->assertStringEndsWith('/pwa/icon-512.png', $this->image($page));
        $page->assertSee('name="twitter:image" content="'.config('app.url').'/pwa/icon-192.png"', false);

        config(['seo-social.enabled' => false]);
        $fallback = $this->get($path.'?lang=lt')->assertOk()->assertDontSee('/seo/social/');
        $this->assertStringEndsWith('/pwa/jobboard-share.png', $this->image($fallback));
    }

    public function test_card_probe_does_not_make_an_authenticated_view_available_as_a_public_image(): void
    {
        $this->requireRasterizer();
        $job = JobListing::factory()->published()->create(['country' => 'LT', 'city' => 'Vilnius']);
        $image = $this->image($this->get('/jobs/'.$job->slug)->assertOk());
        $owner = $job->company->user;
        $this->actingAs($owner)->get($image)->assertOk()->assertHeaderMissing('Set-Cookie');
        $this->assertAuthenticatedAs($owner);

        $job->update(['status' => 'closed']);
        $this->get($image)->assertNotFound();
        $this->assertAuthenticatedAs($owner);
    }

    private function image(TestResponse $response): string
    {
        $this->assertSame(1, preg_match('~<meta property="og:image" content="([^"]+)"~', $response->getContent(), $matches));

        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);
    }

    private function requireRasterizer(): void
    {
        if (! function_exists('imagettftext')) {
            $this->markTestSkipped('GD with FreeType is required to verify generated PNGs.');
        }
    }
}
