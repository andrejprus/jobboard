<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Http\Requests\Jobs\JobSearchRequest;
use App\Http\Requests\Support\PublicPageRequest;
use App\Http\Resources\Jobs\PartnerVacancyResource;
use App\Http\Resources\Jobs\UztVacancyResource;
use App\Models\Settings\PlatformSetting;
use App\Queries\Jobs\ExternalVacancyConditions;
use App\Queries\Jobs\JobQuery;
use App\Queries\Jobs\PartnerSearch;
use App\Queries\Jobs\PublicHomeQuery;
use App\Queries\Jobs\UztSearch;
use App\Services\Jobs\EuropeanJobsPage;
use App\Services\Jobs\Seo\JobPostingContent;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

final class PublicJobsPageController
{
    public function home(PublicHomeQuery $home, PublicPage $seo): Response
    {
        $locale = app()->getLocale();
        $content = $home->read($locale, indexableOnly: true);
        $settings = PlatformSetting::resolved();
        $quick = array_filter($content['quick_counts'], static fn (int $count): bool => $count > 0);
        if (! $settings['ui_search_salary']) {
            unset($quick['salary']);
        }
        $title = __('seo.pages.home_title');
        $description = __('seo.pages.home_description');

        return PublicPage::render([
            ...$seo->metadata(route('web.public.home', absolute: false), $title, $description, type: 'home', variables: [
                'jobs_count' => $content['total_jobs'], 'company_count' => $content['total_hiring_companies'],
            ]),
            'publicEntry' => 'resources/js/modules/public/pages/HomeView.vue',
            'publicRoute' => 'home',
            'publicContent' => [
                'title' => $title,
                'intro' => $description,
                'jobs' => $content['latest_jobs'],
                'uzt' => UztVacancyResource::collection($content['uzt']?->getCollection() ?? collect())->resolve(request()),
                'partners' => PartnerVacancyResource::collection($content['partners']?->getCollection() ?? collect())->resolve(request()),
                'companies' => $settings['ui_home_companies'] ? $content['companies'] : [],
                'home' => [
                    'quick' => $quick,
                    'categories' => $settings['ui_home_categories'] ? $content['categories'] : [],
                    'professions' => $content['popular_professions'],
                    'cities' => $content['cities']->map(static fn ($city) => [
                        'name' => $city['name'].', '.JobPostingContent::countryName($city['country'], $locale),
                        'flag' => PublicPage::countryFlag($city['country']),
                        'jobs_count' => $city['jobs_count'],
                        'filters' => isset($city['city_id'])
                            ? ['country_code' => $city['country'], 'region_id' => $city['region_id'] ?? null, 'city_id' => $city['city_id']]
                            : ['city' => $city['name'], 'country' => $city['country']],
                    ]),
                ],
            ],
        ]);
    }

    public function europe(EuropeanJobsPage $directory, PublicPage $seo): Response
    {
        $content = $directory->content(app()->getLocale());

        return PublicPage::render([
            ...$seo->metadata(route('web.public.jobs-in-europe', absolute: false), $content['title'], $content['intro'], type: 'discovery'),
            'publicEntry' => 'resources/js/modules/jobs/pages/EuropeJobsView.vue',
            'publicRoute' => 'jobs-in-europe',
            'publicContent' => $content,
        ]);
    }

    public function index(
        PublicPageRequest $request,
        PartnerSearch $partners,
        UztSearch $uzt,
        JobQuery $jobs,
        PublicPage $seo,
        ExternalVacancyConditions $conditions,
    ): Response {
        $variant = $request->isSearchVariant();
        $external = $foreign = null;
        $filters = [];
        try {
            $search = $variant ? app(JobSearchRequest::class) : null;
            $filters = $search?->safe()->except('page') ?? [];
            $number = $request->pageNumber();
            $foreign = $partners->page($filters, $number, conditions: $conditions);
            $external = $uzt->page($filters, $number, conditions: $conditions);
            $page = $jobs->publicSummaryPage($number, $filters, $search?->location());
        } catch (ValidationException) {
            // Let the interactive form explain invalid search parameters without redirecting.
            $external = $foreign = null;
            $page = null;
        }
        $last = max($page?->lastPage() ?? $request->pageNumber(), $external?->lastPage() ?? 1, $foreign?->lastPage() ?? 1);
        if (! $request->isValidPage($last)) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $title = __('seo.pages.jobs_title');
        $description = __('seo.pages.jobs_description');

        return PublicPage::render([
            ...$seo->metadata(route('web.public.jobs', absolute: false), $title, $description, ! $variant, page: $request->pageNumber(), type: 'jobs',
                variables: ['jobs_count' => ($page?->total() ?? 0) + ($external?->total() ?? 0) + ($foreign?->total() ?? 0)]),
            'publicEntry' => 'resources/js/modules/jobs/pages/JobIndex.vue',
            'publicRoute' => 'jobs',
            'publicContent' => ['title' => $title, 'intro' => $description, 'jobs' => $page?->items() ?? [],
                'partners' => PartnerVacancyResource::collection($foreign?->getCollection() ?? collect())->resolve($request),
                'uzt' => UztVacancyResource::collection($external?->getCollection() ?? collect())->resolve($request),
                'page' => $request->pageNumber(), 'lastPage' => $last, 'pagination_query' => $filters, 'path' => route('web.public.jobs', absolute: false)],
        ]);
    }
}
