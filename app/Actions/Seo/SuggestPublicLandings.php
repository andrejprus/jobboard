<?php

namespace App\Actions\Seo;

use App\Models\JobCategories\JobType;
use App\Models\Seo\SeoLandingPage;
use App\Queries\Seo\PublishedLandingJobs;
use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Support\Facades\Schema;

final readonly class SuggestPublicLandings
{
    public function __construct(
        private PublishedLandingJobs $jobs,
        private ManagedLanguage $languages,
        private SeoConfiguration $configuration,
    ) {}

    public function handle(bool $dryRun): array
    {
        $existing = Schema::hasTable((new SeoLandingPage)->getTable());
        $drafts = [];
        $created = 0;
        if ($existing) {
            foreach ($this->candidates() as $slug => $path) {
                if ($this->jobs->forSearchPath($path, limit: 1)->isEmpty()) {
                    continue;
                }
                foreach ($this->languages->activeLanguages()->pluck('code') as $locale) {
                    $identity = ['slug' => $slug, 'locale' => $locale];
                    if (SeoLandingPage::query()->where($identity)->exists()) {
                        continue;
                    }
                    $copy = __("seo.landings.$slug", locale: $locale);
                    if (! is_array($copy) || array_filter($copy) === []) {
                        continue;
                    }
                    $drafts[] = $identity;
                    if (! $dryRun) {
                        $record = SeoLandingPage::query()->firstOrCreate($identity, [
                            ...$copy, 'search_path' => $path, 'indexable' => false, 'approved' => false, 'version' => 1,
                        ]);
                        $created += (int) $record->wasRecentlyCreated;
                    }
                }
            }
        }

        return ['registry_available' => $existing, 'dry_run' => $dryRun, 'drafts' => $drafts, 'created' => $created];
    }

    public function emptyPublished(): array
    {
        $empty = [];
        foreach ($this->configuration->indexableLandings() as $landing) {
            if ($this->jobs->forSearchPath($landing->search_path, limit: 1)->isEmpty()) {
                $empty[] = ['slug' => $landing->slug, 'locale' => $landing->locale];
            }
        }

        return $empty;
    }

    private function candidates(): array
    {
        $paths = [
            'remote' => route('web.public.jobs', ['work_mode' => 'remote'], absolute: false),
            'internships' => route('web.public.jobs', ['internship' => 1], absolute: false),
            'no-experience' => route('web.public.jobs', ['no_experience' => 1], absolute: false),
        ];
        $partTime = JobType::query()->whereIn('slug', ['part-time', 'part_time'])->value('id');
        if ($partTime !== null) {
            $paths['part-time'] = route('web.public.jobs', ['employment_type' => $partTime], absolute: false);
        }

        return $paths;
    }
}
