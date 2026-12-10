<?php

namespace App\Http\Resources\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Enums\Jobs\JobWorkMode;
use App\Models\Jobs\JobListing;
use App\Rules\Geography\ValidCountryCode;
use App\Support\Jobs\ApplicationDeadline;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;
use Locale;

final class JobPageMetadata extends JsonResource
{
    public function toArray(Request $request): array
    {
        $job = $this->resource;
        if ($job?->status !== JobStatus::Active) {
            return ['noIndex' => true];
        }

        $canonical = route('web.jobs.show', ['slug' => $job->slug]);

        return [
            'pageTitle' => __('seo.jobs.title', ['title' => $job->title, 'site' => config('app.name')]),
            'pageDescription' => Str::limit(Str::squish(strip_tags($job->description ?? '')), 157),
            'canonicalUrl' => $canonical,
            'jobPosting' => $this->jobPosting($job, $canonical),
        ];
    }

    private function jobPosting(JobListing $job, string $canonical): ?array
    {
        $form = $job->jobFormDetails?->publicProjection($job->description) ?? [];
        $description = trim(strip_tags($job->description ?? ''));
        $posted = $job->published_at ?? $job->created_at;
        $company = $job->company?->name;
        if ($posted === null || ! $company || $description === '' || $description === $job->title) {
            return null;
        }

        $deadline = $form['conditions']['application_deadline'] ?? null;
        $applicationEnd = is_string($deadline) ? ApplicationDeadline::instant($deadline) : null;
        if ($deadline !== null && ($applicationEnd === null || $applicationEnd->isPast())) {
            return null;
        }
        $end = $job->expires_at;
        if ($applicationEnd !== null && ($end === null || $applicationEnd->lessThan($end))) {
            $end = $applicationEnd;
        }

        $location = $form['location'] ?? [];
        $primary = [
            ...$location,
            'country' => $location['country'] ?? $job->country,
            'city_name' => $location['city_name'] ?? $job->city,
        ];
        $places = array_values(array_filter(array_map(self::place(...), [$primary, ...($form['additional_locations'] ?? [])])));
        $remote = ($form['work_format'] ?? null) === JobWorkMode::Remote->referenceCode();
        $eligibleCountries = $remote ? array_values(array_filter($location['remote_countries'] ?? [], self::countryCode(...))) : [];
        if (($remote && $eligibleCountries === []) || (! $remote && $places === [])) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $job->title,
            'description' => '<p>'.nl2br(e($description), false).'</p>',
            'datePosted' => $posted->toAtomString(),
            'url' => $canonical,
            'hiringOrganization' => ['@type' => 'Organization', 'name' => $company],
            ...($end === null ? [] : ['validThrough' => $end->toAtomString()]),
            ...($places === [] ? [] : ['jobLocation' => $places]),
            ...($remote ? [
                'jobLocationType' => 'TELECOMMUTE',
                'applicantLocationRequirements' => array_map(static fn (string $code) => [
                    '@type' => 'Country',
                    'identifier' => $code,
                    'name' => (class_exists(Locale::class) ? Locale::getDisplayRegion('en_'.$code, 'en') : null) ?: $code,
                ], $eligibleCountries),
            ] : []),
        ];
    }

    private static function place(array $location): ?array
    {
        if (! self::countryCode($location['country'] ?? null)) {
            return null;
        }

        return ['@type' => 'Place', 'address' => array_filter([
            '@type' => 'PostalAddress',
            'addressCountry' => $location['country'],
            'addressLocality' => $location['city_name'] ?? null,
            'streetAddress' => $location['address'] ?? null,
            'postalCode' => $location['postal_code'] ?? null,
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '')];
    }

    private static function countryCode(mixed $value): bool
    {
        return is_string($value) && ValidCountryCode::allows($value);
    }
}
