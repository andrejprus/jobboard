<?php

namespace App\Queries\Seo;

use App\Data\Seo\SeoLandingInsights;
use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\SalaryPeriod;
use App\Enums\Jobs\SalaryTaxType;
use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Queries\Geography\SearchLocationsQuery;
use App\Queries\Jobs\JobDiscoveryTaxonomy;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\MinorUnits;
use App\Support\SalaryAmounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final readonly class PublishedLandingMetrics
{
    private const RECENT_JOB_SAMPLE = 100;

    private const JOB_PREVIEW = 10;

    private const RELATED_LIMIT = 6;

    private const MIN_SALARY_LISTINGS = 5;

    private const MIN_SALARY_COMPANIES = 3;

    public function __construct(
        private PublishedLandingJobs $published,
        private SearchLocationsQuery $locations,
    ) {}

    public function read(string $path, string $locale): SeoLandingInsights
    {
        $selection = PublishedLandingJobs::selection($path);
        if ($selection === null) {
            return new SeoLandingInsights(new Collection, 0);
        }

        $sample = [];
        $total = 0;
        // Check the application deadline and channel for each result without retaining the whole catalogue.
        foreach ($this->published->matching($selection) as $job) {
            if ($total < self::RECENT_JOB_SAMPLE) {
                $sample[] = $job;
            }
            $total++;
        }
        $jobs = new Collection($sample);
        $searchPath = route('web.public.jobs', $selection['filters'], absolute: false);
        if ($total === 0) {
            return new SeoLandingInsights($jobs, 0, $searchPath);
        }
        $categoryQuery = Category::query()->visibleForDiscovery()->with('referenceEntry')
            ->whereKey($jobs->pluck('category_id')->unique()->all());
        JobDiscoveryTaxonomy::localizedOrder($categoryQuery, $locale);
        $categories = $categoryQuery->orderBy('id')->get()->keyBy('id');

        return new SeoLandingInsights(
            $jobs->take(self::JOB_PREVIEW),
            $total,
            $searchPath,
            [
                'companies' => $this->companies($jobs),
                'categories' => $this->categories($categories, $locale),
                'professions' => $this->professions($jobs, $categories, self::positiveId($selection['filters']['profession_id'] ?? null), $locale),
                'locations' => $this->locations($jobs, $selection['location'], $locale),
            ],
            $this->salaries($jobs, $locale),
        );
    }

    /** @param Collection<int, JobListing> $jobs */
    private function companies(Collection $jobs): array
    {
        return collect(array_map(fn (JobListing $job) => $job->company, $jobs->all()))
            ->filter(fn ($company): bool => $company instanceof Company && filled($company->slug) && filled($company->name))
            ->unique('id')
            ->take(self::RELATED_LIMIT)->map(fn ($company): array => [
                'title' => $company->name, 'path' => route('web.public.company', ['slug' => $company->slug], absolute: false),
            ])->values()->all();
    }

    /** @param Collection<int, Category> $categories */
    private function categories(Collection $categories, string $locale): array
    {
        return $categories->take(self::RELATED_LIMIT)
            ->map(fn (Category $category): array => [
                'title' => $category->referenceEntry === null ? $category->name : ReferenceCatalog::label($category->referenceEntry, $locale, fallbackName: $category->name),
                'path' => route('web.discovery.taxonomy', ['kind' => 'categories', 'entry' => $category->id], absolute: false),
            ])->values()->all();
    }

    /**
     * @param  Collection<int, JobListing>  $jobs
     * @param  Collection<int, Category>  $categories
     */
    private function professions(Collection $jobs, Collection $categories, ?int $selected, string $locale): array
    {
        $registryParents = $categories->pluck('referenceEntry.id')->filter();
        $subcategoryIds = $jobs->pluck('jobFormDetails.subcategory_id')->filter();
        $parents = $registryParents->merge($subcategoryIds)->unique()->values()->all();
        $ids = $jobs->pluck('jobFormDetails.profession_id')->push($selected)->filter()->unique()->values()->all();
        $lpk = static fn (Builder $sources) => $sources->where('source', LpkDataset::SOURCE);
        $entries = ReferenceEntry::query()->where('kind', ReferenceKind::Professions)->where('active', true)
            ->withoutInactiveAncestors()->where(static fn (Builder $candidates) => $candidates->whereKey($ids)
            ->orWhere(static fn (Builder $legacy) => $legacy->whereIn('parent_id', $parents)->where(JobDiscoveryTaxonomy::legacyProfession(...))))
            ->withExists(['sourceRecords as lpk' => $lpk, 'parent as lpk_branch' => static fn (Builder $branch) => $branch
                ->where('kind', ReferenceKind::Subcategories)->whereHas('sourceRecords', $lpk)])
            ->with('parent.parent')
            ->orderByDesc('lpk')->orderBy('sort_order')->orderBy('id')->limit(200)->get();

        $links = [];
        foreach ($entries as $entry) {
            $parent = $entry->parent;
            $subcategory = $parent?->kind === ReferenceKind::Subcategories->value ? $parent : null;
            $categoryId = ($subcategory === null ? $parent : $parent->parent)?->native_id;
            $flat = $entry->getAttribute('lpk') || $entry->getAttribute('lpk_branch');
            $legacyNames = $flat ? [] : self::legacyNames($entry);
            $matches = $categoryId !== null && $categories->has($categoryId)
                && $jobs->contains(static fn (JobListing $job): bool => (int) $job->category_id === (int) $categoryId
                    && ($subcategory === null || (int) $job->jobFormDetails?->subcategory_id === $subcategory->id)
                    && self::matchesProfession($job, $entry->id, $legacyNames));
            if ($matches || $entry->id === $selected) {
                $filters = ['profession_id' => $entry->id];
                if ($flat && $subcategory !== null) {
                    $filters += ['category_id' => $categoryId, 'subcategory_id' => $subcategory->id];
                }
                $links[] = [
                    'title' => ReferenceCatalog::label($entry, $locale),
                    'path' => $matches && ! $flat
                        ? route('web.discovery.taxonomy', ['kind' => 'professions', 'entry' => $entry->id], absolute: false)
                        : route('web.public.jobs', $filters, absolute: false),
                ];
            }
            if (count($links) === self::RELATED_LIMIT) {
                break;
            }
        }

        return $links;
    }

    /** @return list<string> */
    private static function legacyNames(ReferenceEntry $entry): array
    {
        $labels = json_decode($entry->labels ?? '{}', true);
        $names = [$entry->name, ...array_values(is_array($labels) ? $labels : [])];

        return array_values(array_filter($names, static fn (mixed $name): bool => is_string($name) && trim($name) !== ''));
    }

    /** @param list<string> $legacyNames */
    private static function matchesProfession(JobListing $job, int $professionId, array $legacyNames): bool
    {
        $id = $job->jobFormDetails?->profession_id;
        if ($id !== null) {
            return (int) $id === $professionId;
        }

        foreach ($legacyNames as $name) {
            if (str_contains(strtolower($job->title), strtolower($name))) {
                return true;
            }
        }

        return false;
    }

    /** @param Collection<int, JobListing> $jobs */
    private function locations(Collection $jobs, array $selected, string $locale): array
    {
        $locations = $jobs->pluck('jobFormDetails.data.location')->filter(fn ($place): bool => is_array($place)
            && is_string($place['country'] ?? null))
            ->map(static fn (array $place): array => [
                'country' => $place['country'],
                'city_id' => self::positiveId($place['city_id'] ?? null),
                'region_id' => self::positiveId($place['region_id'] ?? null),
            ]);
        $cities = $this->locations->available('city')
            ->whereKey($locations->pluck('city_id')->filter()->unique()->values()->all())->get()->keyBy('id');
        $regions = $this->locations->available('region')
            ->whereKey($locations->pluck('region_id')->filter()->unique()->values()->all())->get()->keyBy('id');
        $countries = $this->locations->available('country')->whereIn('code', $locations->pluck('country')->filter()->unique())->get()->keyBy('code');

        $links = [];
        foreach ([$selected['country'], $selected['region'], $selected['city']] as $entry) {
            if ($entry !== null) {
                $links[] = $this->geographyLink($entry, $locale);
            }
        }
        foreach ($locations as $place) {
            $country = $countries->get($place['country']);
            if (! $country instanceof Country) {
                continue;
            }
            $city = $cities->get($place['city_id']);
            $region = $regions->get($place['region_id']);
            if ($city instanceof City && (int) $city->country_id === (int) $country->id
                && self::positiveId($city->region_id) === $place['region_id']) {
                $links[] = $this->geographyLink($city, $locale);
            } elseif ($region instanceof Region && (int) $region->country_id === (int) $country->id) {
                $links[] = $this->geographyLink($region, $locale);
            } else {
                $links[] = $this->geographyLink($country, $locale);
            }
        }

        return collect($links)->unique('path')->take(self::RELATED_LIMIT)->values()->all();
    }

    private static function positiveId(mixed $value): ?int
    {
        return (is_int($value) || is_string($value)) && preg_match('/\A[1-9][0-9]{0,17}\z/', (string) $value)
            ? (int) $value : null;
    }

    private function geographyLink(City|Region|Country $entry, string $locale): array
    {
        return [
            'title' => ReferenceCatalog::label($entry, $locale),
            'path' => route('web.discovery.geography', [
                'kind' => match (true) {
                    $entry instanceof City => 'cities',
                    $entry instanceof Region => 'regions',
                    default => 'countries',
                },
                'entry' => $entry->id,
            ], absolute: false),
        ];
    }

    /** @param Collection<int, JobListing> $jobs */
    private function salaries(Collection $jobs, string $locale): array
    {
        $groups = [];
        foreach ($jobs as $job) {
            $salary = self::formData($job)['salary'] ?? [];
            $currency = $salary['currency'] ?? null;
            $period = $salary['period'] ?? null;
            $basis = $salary['basis'] ?? null;
            if (! in_array($salary['visible'] ?? false, [true, 1, '1'], true)
                || ! is_string($currency) || ! is_string($period) || SalaryPeriod::tryFrom($period) === null
                || ! in_array($basis, [SalaryTaxType::Gross->value, SalaryTaxType::Net->value], true)) {
                continue;
            }
            $min = MinorUnits::of($salary['min'] ?? null, $currency);
            $max = MinorUnits::of($salary['max'] ?? null, $currency);
            if ($min === null || $max === null || $min <= 0 || $max < $min) {
                continue;
            }
            $currency = strtoupper($currency);
            $key = $currency.'-'.$period.'-'.$basis;
            $groups[$key][] = [$min, $max, $job->company_id];
        }
        ksort($groups);
        uasort($groups, fn (array $first, array $second): int => count($second) <=> count($first));

        $summaries = [];
        foreach ($groups as $key => $offers) {
            if (count($offers) < self::MIN_SALARY_LISTINGS || count(array_unique(array_column($offers, 2))) < self::MIN_SALARY_COMPANIES) {
                continue;
            }
            [$currency, $period, $basis] = explode('-', $key);
            $scale = MinorUnits::scale($currency);
            $label = SalaryAmounts::jobLabel([
                'currency' => $currency, 'period' => $period,
                'min' => MinorUnits::major($this->median(array_column($offers, 0)), $scale),
                'max' => MinorUnits::major($this->median(array_column($offers, 1)), $scale),
            ], $locale);
            $summaries[] = ['label' => $label.' · '.__('enums.salary_tax_type.'.$basis.'.label', locale: $locale), 'count' => count($offers)];
            if (count($summaries) === 3) {
                break;
            }
        }

        return $summaries;
    }

    /** @param list<int> $amounts */
    private function median(array $amounts): int
    {
        sort($amounts);
        $middle = intdiv(count($amounts), 2);

        return count($amounts) % 2 === 1 ? $amounts[$middle]
            : $amounts[$middle - 1] + intdiv($amounts[$middle] - $amounts[$middle - 1], 2);
    }

    private static function formData(JobListing $job): array
    {
        return $job->jobFormDetails instanceof JobFormDetails ? $job->jobFormDetails->data ?? [] : [];
    }
}
