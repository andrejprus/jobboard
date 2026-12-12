<?php

namespace App\Actions\Seo\Indexing;

use App\Enums\Seo\IndexingStatus;
use App\Enums\Seo\IndexingType;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Seo\IndexingRequest;
use App\Services\Jobs\Seo\JobSeoEligibility;
use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\SeoConfiguration;
use App\Services\Seo\SeoService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

final readonly class QueueJobIndexing
{
    private const RELATIONS = ['company.user', 'jobFormDetails'];

    public function __construct(
        private JobSeoEligibility $eligibility,
        private ManagedLanguage $languages,
        private SeoConfiguration $seo,
        private SeoService $metadata,
    ) {}

    public static function captures(): bool
    {
        return config('seo-indexing.capture') && self::origin() !== null;
    }

    public static function origin(): ?string
    {
        $url = config('seo-indexing.site_url');
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])
            || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []) {
            return null;
        }

        return rtrim($url, '/');
    }

    public function eligible(JobListing $job): bool
    {
        return $this->admission($job)[1];
    }

    public function record(int $jobId, ?string $formerSlug = null, bool $previouslyEligible = false, ?JobFormDetails $formerForm = null): void
    {
        if (! self::captures()) {
            return;
        }

        (new IndexingRequest)->getConnection()->transaction(function () use ($jobId, $formerSlug, $previouslyEligible, $formerForm): void {
            $job = JobListing::query()->with(self::RELATIONS)->find($jobId);
            if ($formerSlug !== null && $formerSlug !== $job?->slug) {
                $owner = JobListing::query()->where('slug', $formerSlug)->with(self::RELATIONS)->first();
                if ($owner === null || ! $this->admission($owner)[0]) {
                    $this->deleteIfKnown($jobId, $formerSlug, $previouslyEligible);
                }
            }
            if ($job === null) {
                return;
            }
            [$indexable, $eligible] = $this->admission($job);
            if ($eligible) {
                $this->append($jobId, $job->slug, IndexingType::Updated, $this->fingerprint($job), $this->nextReview($job));

                return;
            }

            if ($indexable) {
                $this->suppressIneligibleUpdate($jobId, $job->slug);

                return;
            }

            if ($formerForm !== null) {
                $previous = (clone $job)->setRelation('jobFormDetails', $formerForm);
                $previouslyEligible = $previouslyEligible || $this->eligible($previous);
            }
            $this->deleteIfKnown($jobId, $job->slug, $previouslyEligible && ($formerSlug === null || $formerSlug === $job->slug));
        }, attempts: 5);
    }

    public function reconcileDue(int $limit): void
    {
        foreach (IndexingRequest::query()->where('review_at', '<=', now())->where('type', IndexingType::Updated)
            ->whereNewerRequest(false)
            ->orderBy('review_at')->orderBy('id')->limit($limit)->get(['job_id', 'slug']) as $request) {
            $this->record($request->job_id, $request->slug, true);
        }
    }

    /** @return array{scanned: int, next_after_id: int, complete: bool, reason: ?string} */
    public function backfill(int $afterId = 0, int $limit = 100): array
    {
        $afterId = max(0, $afterId);
        $limit = max(1, min(250, $limit));
        if (! self::captures()) {
            return ['scanned' => 0, 'next_after_id' => $afterId, 'complete' => false, 'reason' => 'capture_unavailable'];
        }

        $ids = JobListing::query()->where('id', '>', $afterId)->whereNotNull('published_at')->orderBy('id')->limit($limit + 1)->pluck('id');
        $batch = $ids->take($limit);
        foreach ($batch as $id) {
            $this->record((int) $id);
        }

        return [
            'scanned' => $batch->count(), 'next_after_id' => (int) ($batch->last() ?? $afterId),
            'complete' => $ids->count() <= $limit, 'reason' => null,
        ];
    }

    public function refreshClaim(IndexingRequest $request): bool
    {
        if (self::origin() === null || $request->url !== $this->url($request->slug)) {
            return false;
        }

        $owner = JobListing::query()->where('slug', $request->slug)->with(self::RELATIONS)->first();
        [$indexable, $eligible] = $owner === null ? [false, false] : $this->admission($owner);
        $matches = match ($request->type) {
            IndexingType::Updated => $owner !== null && (int) $owner->id === $request->job_id && $eligible
                && $request->fingerprint === $this->fingerprint($owner),
            IndexingType::Deleted => ! $indexable,
        };
        if (! $matches) {
            $this->record($owner->id ?? $request->job_id, $request->slug, $request->type === IndexingType::Updated);

            return false;
        }

        return ! IndexingRequest::query()->where('url', $request->url)->where('id', '>', $request->id)->exists();
    }

    /** @return array{bool, bool} General indexability and eligibility for a Google Jobs update. */
    private function admission(JobListing $job): array
    {
        if (! $this->eligibility->indexable($job->loadMissing(self::RELATIONS))) {
            return [false, false];
        }

        $locale = $this->languages->activeLanguages()->first()->code ?? app()->getLocale();
        $path = route('web.jobs.show', ['slug' => $job->slug], absolute: false);
        $settings = $this->seo->settings($locale);
        $override = $this->seo->overrides($path, $locale);
        $robots = $override['robots'] ?? $this->seo->template('job', $locale)['robots'] ?? '';
        $indexable = $settings['indexing_enabled'] && ! str_contains($robots, 'noindex');

        return [$indexable, $indexable && $settings['structured_data_enabled']
            && $this->metadata->canonicalPath($path, $override['canonical_path'] ?? null, $locale) === $path
            && $this->eligibility->eligible($job)];
    }

    private function suppressIneligibleUpdate(int $jobId, string $slug): void
    {
        $latest = $this->forSlug($slug)->where('job_id', $jobId)->latest('id')->first();
        if ($latest === null || $latest->type !== IndexingType::Updated) {
            return;
        }
        if (in_array($latest->status, [IndexingStatus::Pending, IndexingStatus::Failed], true)) {
            $latest->status = IndexingStatus::Superseded;
        }
        $latest->review_at = now()->toImmutable()->addDay();
        $latest->save();
    }

    private function deleteIfKnown(int $jobId, string $slug, bool $previouslyEligible): void
    {
        $known = $this->forSlug($slug)->where('job_id', $jobId)->where('type', IndexingType::Updated)->exists();
        if ($known || $previouslyEligible) {
            $this->append($jobId, $slug, IndexingType::Deleted);
        }
    }

    private function append(int $jobId, string $slug, IndexingType $type, ?string $fingerprint = null, ?CarbonInterface $review = null): void
    {
        $query = $this->forSlug($slug);
        $latest = (clone $query)->latest('id')->first();
        if ($latest !== null && $latest->status !== IndexingStatus::Superseded && $latest->job_id === $jobId
            && $latest->type === $type && $latest->fingerprint === $fingerprint) {
            if ($review !== null && $latest->review_at?->lessThanOrEqualTo(now())) {
                $latest->update(['review_at' => $review]);
            }

            return;
        }

        $query->whereIn('status', [IndexingStatus::Pending, IndexingStatus::Failed])->update([
            'status' => IndexingStatus::Superseded,
        ]);
        IndexingRequest::query()->create([
            'job_id' => $jobId, 'slug' => $slug, 'url' => $this->url($slug), 'type' => $type, 'fingerprint' => $fingerprint,
            'status' => IndexingStatus::Pending, 'available_at' => now(), 'review_at' => $review,
        ]);
    }

    /** @return Builder<IndexingRequest> */
    private function forSlug(string $slug): Builder
    {
        return IndexingRequest::query()->where('url', $this->url($slug));
    }

    private function url(string $slug): string
    {
        return self::origin().route('web.jobs.show', ['slug' => $slug], absolute: false);
    }

    private function fingerprint(JobListing $job): string
    {
        $form = $job->jobFormDetails?->publicProjection($job->description);
        unset($form['contact']);

        return hash('sha256', json_encode([
            $job->only(['title', 'description', 'city', 'location', 'country', 'salary_range', 'currency', 'published_at', 'expires_at', 'job_type_id', 'category_id']),
            $job->company->only(['id', 'name', 'slug', 'website', 'logo']),
            $form,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function nextReview(JobListing $job): CarbonInterface
    {
        $review = now()->addDay();
        $end = $this->eligibility->deadline($job);

        return $end !== null && $end->lessThan($review) ? $end : $review;
    }
}
