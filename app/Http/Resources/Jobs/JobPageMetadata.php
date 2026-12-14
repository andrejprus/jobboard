<?php

namespace App\Http\Resources\Jobs;

use App\Enums\Jobs\SalaryPeriod;
use App\Models\Jobs\JobListing;
use App\Services\Jobs\Seo\JobPostingContent;
use App\Services\Jobs\Seo\JobSeoEligibility;
use App\Support\MinorUnits;
use App\Support\PublicPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobPageMetadata extends JsonResource
{
    /** @param list<array{title:string, path:string, icon:string}> $taxonomy */
    public function __construct(?JobListing $resource, private readonly array $taxonomy = [])
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $job = $this->resource;
        if ($job === null) {
            return ['noIndex' => true];
        }

        $path = route('web.jobs.show', ['slug' => $job->slug], absolute: false);
        $company = $job->company?->name;
        $headTitle = $company ? $job->title.' — '.$company : $job->title;
        $publicPage = app(PublicPage::class);
        $eligibility = app(JobSeoEligibility::class);
        $presentation = app(JobPostingContent::class);
        $form = $job->jobFormDetails?->publicProjection() ?? [];
        $content = $presentation->present($job, $form);
        $salary = $form['salary'] ?? [];
        $location = $form['location'] ?? [];
        $eligible = $eligibility->eligible($job);
        $link = static fn (string $path): string => $request->query->has('lang')
            ? $publicPage->localizedUrl($path, app()->getLocale()) : PublicPage::absoluteUrl($path);
        $breadcrumbs = [
            ['title' => __('seo.pages.home_link'), 'url' => $link(route('web.public.home', absolute: false))],
            ...array_map(static fn (array $node): array => ['title' => $node['title'], 'icon' => $node['icon'], 'url' => $link($node['path'])], $this->taxonomy),
            ['title' => $job->title, 'icon' => 'jobs', 'url' => PublicPage::absoluteUrl($path)],
        ];
        $page = $publicPage->metadata(
            $path, $headTitle, $content['body'], $eligibility->indexable($job), localized: false, type: 'job',
            variables: [
                'job_title' => $job->title, 'company_name' => $company, 'company' => $company,
                'city' => $location['city_name'] ?? $job->city, 'region' => $location['region_name'] ?? null,
                'country' => $location['country'] ?? $job->country,
                'salary_min' => $salary['min'] ?? null, 'salary_max' => $salary['max'] ?? null, 'currency' => $salary['currency'] ?? null,
                '_social_eligible' => $eligible,
                '_social_location' => $this->socialLocation($job, $form, $eligibility, $content),
                '_social_salary' => $salary === [] ? null : $content['salary'],
            ],
            breadcrumbs: $eligible ? $breadcrumbs : [],
        );
        $canonical = $page['canonicalUrl'] ?? null;

        return [
            ...$page,
            'jobPosting' => $eligible && $canonical === PublicPage::absoluteUrl($path)
                ? $this->jobPosting($job, $canonical, $form, $content, $eligibility, $presentation)
                : null,
            'publicEntry' => 'resources/js/modules/jobs/pages/JobShow.vue',
            'publicRoute' => 'job-details',
            'publicContent' => [...$content, 'breadcrumbs' => $breadcrumbs],
        ];
    }

    private function socialLocation(JobListing $job, array $form, JobSeoEligibility $eligibility, array $content): string
    {
        if ($content['remote']) {
            return implode(', ', $content['locations']);
        }

        $place = $eligibility->workplaces($job, $form)[0] ?? [];
        $country = $place['addressCountry'] ?? null;

        return implode(', ', array_filter([
            $place['addressLocality'] ?? null,
            $country === null ? null : JobPostingContent::countryName($country, app()->getLocale()),
        ]));
    }

    private function jobPosting(
        JobListing $job,
        string $canonical,
        array $form,
        array $content,
        JobSeoEligibility $eligibility,
        JobPostingContent $presentation,
    ): array {
        $organization = [
            '@type' => 'Organization',
            'name' => $job->company->name,
        ];
        if ($content['company'] !== null) {
            $organization['url'] = PublicPage::absoluteUrl($content['company']['url']);
        }
        $workplaces = $eligibility->workplaces($job, $form);
        $remote = $eligibility->remote($form);
        $salary = self::salary($form['salary'] ?? []);
        $employment = match ($job->jobType?->slug) {
            'full-time' => 'FULL_TIME',
            'part-time' => 'PART_TIME',
            'contract', 'freelance', 'contractor' => 'CONTRACTOR',
            'temporary' => 'TEMPORARY',
            'internship', 'intern' => 'INTERN',
            'volunteer' => 'VOLUNTEER',
            'per-diem' => 'PER_DIEM',
            default => null,
        };

        return [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $job->title,
            'description' => $presentation->schemaDescription($content),
            'datePosted' => $content['postedAt'],
            'url' => $canonical,
            'identifier' => ['@type' => 'PropertyValue', 'name' => $job->company->name, 'value' => (string) $job->getKey()],
            'hiringOrganization' => $organization,
            'directApply' => false,
            ...$presentation->schemaDetails($content['sections']),
            ...($employment === null ? [] : ['employmentType' => $employment]),
            ...($content['validThrough'] === null ? [] : ['validThrough' => $content['validThrough']]),
            ...($remote ? [] : ['jobLocation' => array_map(static fn (array $address): array => [
                '@type' => 'Place', 'address' => ['@type' => 'PostalAddress', ...$address],
            ], $workplaces)]),
            ...($salary === null ? [] : ['baseSalary' => $salary]),
            ...($remote ? [
                'jobLocationType' => 'TELECOMMUTE',
                'applicantLocationRequirements' => array_map(static fn (string $code): array => [
                    '@type' => 'Country',
                    'identifier' => $code,
                    'name' => JobPostingContent::countryName($code, app()->getLocale()),
                ], $eligibility->remoteCountries($form)),
            ] : []),
        ];
    }

    private static function salary(array $salary): ?array
    {
        $currency = $salary['currency'] ?? null;
        $periodValue = $salary['period'] ?? null;
        $period = is_string($periodValue) ? SalaryPeriod::tryFrom($periodValue) : null;
        if (! is_string($currency) || ($salary['basis'] ?? null) !== 'gross' || $period === null || ($scale = MinorUnits::scale($currency)) === null) {
            return null;
        }
        $min = MinorUnits::of($salary['min'] ?? null, $currency);
        $max = MinorUnits::of($salary['max'] ?? null, $currency);
        if ($min === null || $max === null || $min <= 0 || $max < $min) {
            return null;
        }

        return ['@type' => 'MonetaryAmount', 'currency' => $currency, 'value' => [
            '@type' => 'QuantitativeValue', 'unitText' => strtoupper($period->matchingUnit()->value),
            ...($min === $max ? ['value' => $min / 10 ** $scale] : ['minValue' => $min / 10 ** $scale, 'maxValue' => $max / 10 ** $scale]),
        ]];
    }
}
