<?php

namespace App\Services\Jobs\Seo;

use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobWorkMode;
use App\Models\Jobs\JobListing;
use App\Rules\Geography\ValidCountryCode;
use App\Rules\SafeUrl;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\PublicPage;
use Carbon\CarbonInterface;

final class JobSeoEligibility
{
    public function eligible(JobListing $job): bool
    {
        $description = PublicPage::plain($job->description);
        if (! $this->indexable($job) || $job->published_at === null || blank($job->company->name)
            || blank($job->title) || $description === '' || $description === trim($job->title)) {
            return false;
        }

        $form = $job->jobFormDetails?->publicProjection() ?? [];

        return $this->remote($form) ? $this->remoteCountries($form) !== [] : $this->workplaces($job, $form) !== [];
    }

    public function indexable(JobListing $job): bool
    {
        $owner = $job->company?->user;

        return $owner?->canBeIndexed() === true
            && $job->published_at?->isFuture() !== true
            && $this->application($job) !== null;
    }

    /** @return array{url: string, external: bool}|null */
    public function application(JobListing $job): ?array
    {
        $form = $job->jobFormDetails?->data ?? [];
        $deadline = $form['conditions']['application_deadline'] ?? null;
        if (($deadline !== null && ! is_string($deadline)) || ! $job->acceptsApplications($deadline)
            || $this->deadline($job)?->lessThanOrEqualTo(now()) === true) {
            return null;
        }

        if (($form['application']['method'] ?? null) === ApplicationMethod::External->value) {
            $url = $form['application']['external_url'] ?? null;

            return SafeUrl::allows($url) ? ['url' => $url, 'external' => true] : null;
        }

        $path = route('web.jobs.show', ['slug' => $job->slug, 'action' => 'apply'], absolute: false);

        return ['url' => route('web.workspace', ['cabinet' => 'login', 'redirect' => $path], absolute: false), 'external' => false];
    }

    public function deadline(JobListing $job): ?CarbonInterface
    {
        $deadline = $job->jobFormDetails?->data['conditions']['application_deadline'] ?? null;
        $applicationEnd = is_string($deadline) ? ApplicationDeadline::instant($deadline) : null;
        $expiry = $job->expires_at;

        return $applicationEnd !== null && ($expiry === null || $applicationEnd->lessThan($expiry)) ? $applicationEnd : $expiry;
    }

    public function remote(array $form): bool
    {
        return ($form['work_format'] ?? null) === JobWorkMode::Remote->referenceCode();
    }

    /** @return list<string> */
    public function remoteCountries(array $form): array
    {
        return array_values(array_unique(array_filter((array) ($form['location']['remote_countries'] ?? []), self::countryCode(...))));
    }

    /** @return list<array<string, string>> */
    public function workplaces(JobListing $job, array $form): array
    {
        $location = $form['location'] ?? [];
        $primary = [
            ...$location,
            'country' => $location['country'] ?? $job->country,
            'city_name' => $location['city_name'] ?? $job->city,
        ];
        $workplaces = [];
        foreach ([$primary, ...($form['additional_locations'] ?? [])] as $place) {
            if (! self::countryCode($place['country'] ?? null)) {
                continue;
            }
            $address = array_filter([
                'addressCountry' => $place['country'], 'addressLocality' => $place['city_name'] ?? null,
                'streetAddress' => $place['address'] ?? null, 'postalCode' => $place['postal_code'] ?? null,
            ], static fn (mixed $value): bool => is_string($value) && trim($value) !== '');
            $workplaces[json_encode($address, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)] = $address;
        }

        return array_values($workplaces);
    }

    private static function countryCode(mixed $value): bool
    {
        return is_string($value) && ValidCountryCode::allows($value);
    }
}
