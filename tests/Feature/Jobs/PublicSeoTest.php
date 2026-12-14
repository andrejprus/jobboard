<?php

namespace Tests\Feature\Jobs;

use App\Models\Companies\Company;
use App\Models\Geography\Country;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_pages_render_public_content_and_link_to_equivalent_languages(): void
    {
        $this->withoutVite();
        $company = Company::factory()->create(['name' => 'Northwind Talent', 'description' => 'An engineering team in Lithuania.']);
        $category = Category::factory()->create(['name' => 'Renewable Energy']);
        $job = JobListing::factory()->published()->for($company)->for($category)->create([
            'title' => 'Wind project engineer', 'description' => 'Design equipment for renewable energy projects.', 'country' => 'LT', 'city' => 'Vilnius',
        ]);
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $jobPath = '/jobs/'.$job->slug;
        $companyPath = '/companies/'.$company->slug;
        foreach (['/', '/jobs', $companyPath, '/job-categories/categories/'.$category->id, '/job-locations/countries/'.$country->id] as $path) {
            $this->get($path.'?lang=lt', ['Accept-Language' => 'en'])->assertOk()
                ->assertHeader('Content-Language', 'lt')
                ->assertSee('id="public-page-content"', false)
                ->assertSee('href="'.$jobPath, false)->assertSee($job->title)
                ->assertSee('property="og:title"', false)->assertSee('property="og:description"', false);
        }
        $this->get('/companies?lang=lt')->assertSee($company->name)->assertSee('href="'.$companyPath, false);
        $this->get($companyPath.'?lang=lt')->assertSee($company->description);
        $this->get('/?lang=lt', ['Accept-Language' => 'en'])->assertOk()
            ->assertSee('href="'.url('/').'/_/lang/lt"', false)
            ->assertSee('hreflang="en" href="'.url('/').'/_/lang/en"', false);
        $this->get($jobPath)->assertOk()->assertSee($job->description)->assertSee('application/ld+json');
        $this->get('/sitemap-pages.xml')->assertOk()->assertSee($companyPath)->assertSee('/job-categories/categories/'.$category->id);
    }

    public function test_private_pages_and_thin_landing_pages_are_excluded(): void
    {
        $this->withoutVite();
        foreach (['/candidates/42', '/candidate/resumes', '/employer/dashboard', '/admin', '/chat/52', '/company-invitation', '/email/verify', '/missing-route'] as $path) {
            $this->get($path)->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('id="public-page-content"', false);
            $this->head($path)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $category = Category::factory()->create();
        $path = '/job-categories/categories/'.$category->id;
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')->assertDontSee('rel="canonical"', false);
        $this->head($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->get('/sitemap-pages.xml')->assertDontSee($path);
        $this->get('/companies/absent-company')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, follow');
    }

    public function test_job_posting_requires_a_real_publication_date(): void
    {
        $this->withoutVite();
        $job = JobListing::factory()->published()->create(['published_at' => null, 'country' => 'LT', 'city' => 'Vilnius']);
        $this->get('/jobs/'.$job->slug)->assertOk()->assertSee($job->description)->assertSee('rel="canonical"', false)
            ->assertDontSee('application/ld+json');
        $this->get('/sitemap-jobs-1.xml')->assertOk()->assertSee('/jobs/'.$job->slug);
    }

    public function test_job_posting_uses_public_gross_pay_and_disappears_after_the_application_deadline(): void
    {
        $this->withoutVite()->freezeTime();
        $job = JobListing::factory()->published()->create(['title' => 'Power systems engineer', 'country' => 'LT', 'city' => 'Vilnius']);
        $details = $job->jobFormDetails()->create(['data' => [
            'location' => ['country' => 'LT', 'city_name' => 'Vilnius'],
            'conditions' => ['application_deadline' => now()->addDay()->toDateString()],
            'salary' => ['visible' => true, 'min' => '2500.01', 'max' => '3200', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross'],
        ]]);
        $path = '/jobs/'.$job->slug;
        $response = $this->get($path)->assertOk()->assertSee('2500.01–3200 EUR');
        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $match));
        $posting = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['@type' => 'QuantitativeValue', 'unitText' => 'MONTH', 'minValue' => 2500.01, 'maxValue' => 3200], $posting['baseSalary']['value']);

        $updated = $details->data;
        $updated['salary']['visible'] = false;
        $details->update(['data' => $updated]);
        $this->get($path)->assertOk()->assertDontSee('baseSalary')->assertDontSee('2500.01–3200 EUR');

        $this->travel(2)->days();
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')->assertDontSee('application/ld+json');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/sitemap-jobs-1.xml');
    }
}
