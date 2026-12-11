<?php

namespace App\Queries\Seo;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\JobWorkMode;
use App\Filters\Geography\LocationFilters;
use App\Filters\Jobs\JobSearchFilters;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Services\Jobs\Seo\JobSeoEligibility;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;

final readonly class PublishedLandingJobs
{
    private const TEXT_LIMITS = ['q' => 150, 'country' => 100, 'city' => 100, 'location' => 150];

    private const IDS = ['category_id', 'subcategory_id', 'profession_id', 'employment_type', 'region_id', 'city_id', 'company_id'];

    private const FLAGS = ['internship', 'no_experience'];

    private const BATCH_SIZE = 100;

    public function __construct(private JobSeoEligibility $eligibility) {}

    /** @return Collection<int, JobListing> */
    public function forSearchPath(string $searchPath, int $limit = 10): Collection
    {
        $selection = self::selection($searchPath);

        return new Collection($selection === null ? [] : $this->matching($selection)->take($limit)->all());
    }

    public static function acceptsSearchPath(string $searchPath): bool
    {
        return self::selection($searchPath) !== null;
    }

    /**
     * The editor and public renderer use the same search contract. Validate again
     * at read time because a taxonomy or location can change after publication.
     *
     * @return array{filters: array<string, string>, location: array{country: ?Country, region: ?Region, city: ?City, errors: array<string, string>}}|null
     */
    public static function selection(string $searchPath): ?array
    {
        $prefix = route('web.public.jobs', absolute: false).'?';
        if (strlen($searchPath) > 500 || ! str_starts_with($searchPath, $prefix)
            || strpbrk($searchPath, '#\\') !== false || preg_match('/[\x00-\x20\x7f]|%(?![\da-f]{2})/i', $searchPath)) {
            return null;
        }

        $filters = [];
        foreach (explode('&', substr($searchPath, strlen($prefix))) as $pair) {
            [$key, $encoded] = explode('=', $pair, 2) + ['', ''];
            $value = urldecode($encoded);
            if (isset($filters[$key]) || ! self::validFilter($key, $value)) {
                return null;
            }
            $filters[$key] = isset(self::TEXT_LIMITS[$key]) ? trim($value) : $value;
        }

        $location = LocationFilters::resolve($filters, fail: false);
        if ($location['errors'] !== [] || ! self::activeTaxonomy($filters)) {
            return null;
        }

        ksort($filters);

        return compact('filters', 'location');
    }

    /**
     * @param  array{filters: array<string, string>, location: array}  $selection
     * @return LazyCollection<int, JobListing>
     */
    public function matching(array $selection): LazyCollection
    {
        $query = JobSearchFilters::apply(
            JobListing::query()->available()->withIndexableEmployer()
                ->select(['id', 'company_id', 'category_id', 'status', 'moderation_status', 'is_draft', 'archived_at',
                    'paused_at', 'expires_at', 'published_at', 'publication_order_at', 'title', 'slug', 'city'])
                ->with(['company:id,name,slug,user_id', 'company.user:id,is_demo,blocked_at,account_deleted_at', 'jobFormDetails']),
            $selection['filters'],
            $selection['location'],
        )->orderByPublication()->orderByDesc('id');

        return LazyCollection::make(fn (): Generator => $this->batches($query))
            ->filter(fn (JobListing $job): bool => $this->eligibility->indexable($job));
    }

    /**
     * @param  Builder<JobListing>  $query
     * @return Generator<int, JobListing>
     */
    private function batches(Builder $query): Generator
    {
        $last = null;
        do {
            $batch = clone $query;
            if ($last !== null) {
                $published = $last->qualifyColumn('publication_order_at');
                $id = $last->getQualifiedKeyName();
                $date = $last->getRawOriginal('publication_order_at');
                $batch->where(fn (Builder $page) => $page
                    ->where(fn (Builder $sameDate) => $sameDate->where($published, $date)->where($id, '<', $last->id))
                    ->when($date !== null, fn (Builder $older) => $older->orWhere($published, '<', $date)->orWhereNull($published)));
            }
            $rows = $batch->limit(self::BATCH_SIZE)->get();
            foreach ($rows as $listing) {
                yield $listing;
            }
            $last = $rows->last();
        } while ($rows->count() === self::BATCH_SIZE);
    }

    private static function validFilter(string $key, string $value): bool
    {
        if (isset(self::TEXT_LIMITS[$key])) {
            return mb_check_encoding($value, 'UTF-8') && trim($value) !== ''
                && mb_strlen($value) <= self::TEXT_LIMITS[$key] && preg_match('/[\p{Cc}]/u', $value) === 0;
        }

        return match (true) {
            in_array($key, self::IDS, true) => preg_match('/\A[1-9][0-9]{0,17}\z/', $value) === 1,
            in_array($key, self::FLAGS, true) => $value === '1',
            $key === 'work_mode' => JobWorkMode::tryFrom($value) !== null,
            $key === 'country_code' => preg_match('/\A[A-Z]{2}\z/', $value) === 1,
            default => false,
        };
    }

    private static function activeTaxonomy(array $filters): bool
    {
        if (isset($filters['category_id']) && ! Category::query()->visibleForDiscovery()->whereKey($filters['category_id'])->exists()) {
            return false;
        }
        if (isset($filters['employment_type']) && ! JobType::query()->visibleForDiscovery()->whereKey($filters['employment_type'])->exists()) {
            return false;
        }
        if (isset($filters['subcategory_id']) && ! ReferenceEntry::query()->whereKey($filters['subcategory_id'])
            ->where('kind', ReferenceKind::Subcategories)->where('active', true)->withoutInactiveAncestors()
            ->when(isset($filters['category_id']), fn (Builder $entries) => $entries
                ->whereRelation('parent', 'native_id', $filters['category_id']))
            ->exists()) {
            return false;
        }

        return ! isset($filters['profession_id']) || ReferenceEntry::query()->whereKey($filters['profession_id'])
            ->where('kind', ReferenceKind::Professions)->where('active', true)->withoutInactiveAncestors()->exists();
    }
}
