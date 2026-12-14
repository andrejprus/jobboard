<?php

namespace Tests\Feature\Jobs;

use App\Models\Jobs\JobListing;
use App\Models\Seo\SeoMetadata;
use App\Queries\Jobs\JobQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JobPostingSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_html_and_posting_describe_the_same_vacancy_and_offer_real_links(): void
    {
        $this->withoutVite()->freezeTime();
        $company = $this->employer()->company;
        $job = JobListing::factory()->published()->for($company)->create([
            'title' => 'Platform engineer', 'description' => 'Build accessible hiring tools.',
            'country' => 'LT', 'city' => 'Vilnius',
        ]);
        $related = JobListing::factory()->published()->for($company)->create(['category_id' => $job->category_id]);
        $job->jobFormDetails()->create(['data' => [
            'work_format' => 'hybrid',
            'responsibilities' => ['Design reliable platform services.'],
            'requirements' => ['Commercial PHP experience.'],
            'benefits' => ['A personal learning budget.'],
            'location' => ['country' => 'LT', 'city_name' => 'Vilnius'],
            'additional_locations' => [['country' => 'LV', 'city_name' => 'Rīga', 'address' => 'Private note']],
            'conditions' => ['application_deadline' => now()->addDay()->toDateString()],
            'application' => ['method' => 'external', 'external_url' => 'https://example.test/careers/apply'],
            'salary' => ['visible' => false, 'min' => '8000', 'max' => '9000', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross'],
        ]]);
        $response = $this->get('/jobs/'.$job->slug)->assertOk();
        $html = $response->getContent();
        $posting = $this->posting($html);
        $body = preg_replace('~<head\b[^>]*>.*?</head>~s', '', $html);
        $this->assertStringContainsString('https://example.test/careers/apply', $body);
        $this->assertStringContainsString('/jobs/'.$related->slug, $body);
        $this->assertStringContainsString('Design reliable platform services.', $body);
        $this->assertStringContainsString('Commercial PHP experience.', $body);
        $this->assertStringContainsString('Rīga', $body);
        $this->assertStringContainsString('Design reliable platform services.', $posting['description']);
        $this->assertStringContainsString('Commercial PHP experience.', $posting['description']);
        $this->assertSame('Design reliable platform services.', $posting['responsibilities']);
        $this->assertSame('Commercial PHP experience.', $posting['qualifications']);
        $this->assertSame('A personal learning budget.', $posting['jobBenefits']);
        $this->assertArrayNotHasKey('baseSalary', $posting);
        $this->assertStringNotContainsString('Private note', $html);
        $this->assertSame(now()->addDay()->endOfDay()->toAtomString(), $posting['validThrough']);
        $this->assertFalse($posting['directApply']);
    }

    public function test_zero_structured_salary_is_omitted_from_job_posting(): void
    {
        $this->withoutVite();
        $job = JobListing::factory()->published()->create(['country' => 'LT']);
        $job->jobFormDetails()->create(['data' => ['salary' => [
            'visible' => true, 'min' => '0', 'max' => '0', 'currency' => 'EUR', 'period' => 'monthly', 'basis' => 'gross',
        ]]]);

        $this->assertArrayNotHasKey('baseSalary', $this->posting($this->get('/jobs/'.$job->slug)->assertOk()->getContent()));
    }

    public function test_open_deleted_and_invalid_external_vacancies_are_not_search_eligible(): void
    {
        $this->withoutVite();
        $deleted = JobListing::factory()->published()->for($this->employer(['account_deleted_at' => now()])->company)->create(['country' => 'LT']);
        $invalid = JobListing::factory()->published()->create(['country' => 'LT']);
        $invalid->jobFormDetails()->create(['data' => ['application' => ['method' => 'external', 'external_url' => 'javascript:alert(1)']]]);

        foreach ([$deleted, $invalid] as $job) {
            $this->get('/jobs/'.$job->slug)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
                ->assertDontSee('application/ld+json')->assertDontSee('javascript:alert(1)');
        }
        $this->assertSame([], app(JobQuery::class)->sitemapShards());
    }

    public function test_sitemap_tracks_visible_form_changes_and_removes_jobs_when_time_passes(): void
    {
        $this->withoutVite()->freezeTime();
        $job = JobListing::factory()->published()->create(['country' => 'LT', 'updated_at' => now()->subHour()]);
        $job->jobFormDetails()->create(['data' => ['conditions' => ['application_deadline' => now()->addHour()->toIso8601String()]]]);
        $jobs = app(JobQuery::class);

        $this->assertSame([['slug' => $job->slug, 'lastmod' => now()->toAtomString()]], $jobs->sitemapEntries(1));
        $this->assertSame([$job->slug], $jobs->sitemapSlugs(1));
        $this->travel(2)->hours();
        $this->get('/jobs/'.$job->slug)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
            ->assertDontSee('application/ld+json');
        $this->assertSame([], $jobs->sitemapEntries(1));
        $this->assertSame([], $jobs->sitemapShards());
    }

    public function test_canonical_override_keeps_the_visible_vacancy_but_omits_job_posting_markup(): void
    {
        $this->withoutVite();
        $job = JobListing::factory()->published()->create(['country' => 'LT']);
        $path = '/jobs/'.$job->slug;
        SeoMetadata::query()->create(['path' => $path, 'locale' => 'en', 'data' => ['canonical_path' => '/jobs']]);

        $response = $this->get($path, ['Accept-Language' => 'en'])->assertOk()->assertSee($job->title)
            ->assertSee('<link rel="canonical" href="'.url('/jobs').'" />', false);
        $this->assertStringNotContainsString('"@type":"JobPosting"', $response->getContent());
    }

    private function posting(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json">\s*(.*?)\s*</script>~s', $html, $matches);
        foreach ($matches[1] as $script) {
            $data = json_decode($script, true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === 'JobPosting') {
                return $data;
            }
        }
        $this->fail('The response contains no JobPosting structured data.');
    }
}
