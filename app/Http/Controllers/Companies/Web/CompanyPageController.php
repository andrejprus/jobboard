<?php

namespace App\Http\Controllers\Companies\Web;

use App\Enums\Companies\CompanyProfileVisibility;
use App\Http\Requests\Companies\PublicCompanyPageRequest;
use App\Http\Requests\Support\PublicPageRequest;
use App\Http\Resources\Companies\Public\CompanyListResource;
use App\Queries\Companies\CompanyCatalog;
use App\Services\Companies\PublicCompanyContent;
use App\Support\PublicPage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Response;

final class CompanyPageController
{
    public function index(PublicCompanyPageRequest $request, CompanyCatalog $companies, PublicPage $seo): Response
    {
        $variant = $request->isSearchVariant();
        $page = $companies->paginateDirectory($request->pageNumber(), $request->filters(), $request->user());
        if (! $request->isValidPage($page->lastPage())) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $title = __('seo.pages.companies_title');
        $description = __('seo.pages.companies_description');

        return PublicPage::render([
            ...$seo->metadata(route('web.public.companies', absolute: false), $title, $description, ! $variant, page: $request->pageNumber(), type: 'companies',
                variables: ['company_count' => $page->total()]),
            'publicEntry' => 'resources/js/modules/companies/pages/CompanyIndexView.vue',
            'initialCompanies' => [
                'uri' => $request->getRequestUri(),
                'locale' => app()->getLocale(),
                'data' => CompanyListResource::collection($page->getCollection())->resolve($request),
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            ],
            'publicContent' => ['title' => $title, 'intro' => $description, 'companies' => $page->items(),
                'pagination' => $page, 'pagination_query' => $request->safe()->except('page'), 'path' => route('web.public.companies', absolute: false)],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(PublicPageRequest $request, string $slug, CompanyCatalog $companies, PublicPage $seo, PublicCompanyContent $content): Response
    {
        try {
            [$company, $jobs] = $companies->details($slug, $request->pageNumber(), $request->user());
        } catch (ModelNotFoundException) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        if (! $request->isValidPage($jobs->lastPage())) {
            return PublicPage::render(['noIndex' => true], 404);
        }

        $path = route('web.public.company', ['slug' => $company->slug], absolute: false);
        $profile = $company->publicProfile;
        $business = $profile?->discloses('business_information') ?? true;
        $locale = app()->getLocale();
        $short = $business ? PublicPage::plain($profile?->translated('short_description', $locale, $profile->short_description)) : '';
        $history = $business ? PublicPage::plain($profile?->translated('history', $locale, $profile->history)) : '';
        $body = PublicPage::plain(PublicCompanyContent::description($company)) ?: $history;
        $description = ($short ?: $body) ?: __('seo.pages.company_description', ['name' => $company->name]);
        $public = ($profile->profile_visibility ?? CompanyProfileVisibility::Public) === CompanyProfileVisibility::Public;
        $indexable = $public && ! $request->isSearchVariant() && $company->user?->canBeIndexed() === true
            && ($jobs->total() > 0 || $short !== '' || $body !== '');
        $organization = ['@type' => 'Organization', 'name' => $company->name, 'url' => PublicPage::absoluteUrl($path)];
        $fallbackLocale = (string) config('app.fallback_locale');
        $translations = $business ? array_filter($profile->translations ?? [],
            fn (array $copy): bool => filled($copy['description'] ?? null) || filled($copy['short_description'] ?? null)) : [];
        $locales = $translations === [] ? [] : array_unique([$fallbackLocale, ...array_keys($translations)]);
        $query = $request->query->has('lang') ? ['lang' => $locale] : [];
        $breadcrumbs = [
            ['title' => __('seo.pages.home_link'), 'url' => PublicPage::absoluteUrl(route('web.public.home', $query, false))],
            ['title' => __('seo.pages.companies_title'), 'icon' => 'companies', 'url' => PublicPage::absoluteUrl(route('web.public.companies', $query, false))],
            ['title' => $company->name, 'icon' => 'companies', 'url' => PublicPage::absoluteUrl($path)],
        ];

        return PublicPage::render([
            ...$seo->metadata($path, $public ? $company->name : __('seo.pages.companies_title'),
                $public ? $description : __('seo.pages.companies_description'), $indexable, localized: in_array($locale, $locales, true),
                page: $request->pageNumber(), type: 'company', variables: [
                    'company' => $company->name, 'company_name' => $company->name, 'jobs_count' => $jobs->total(),
                ],
                breadcrumbs: $breadcrumbs, schema: $organization, locales: $locales),
            'publicEntry' => 'resources/js/modules/companies/pages/CompanyShow.vue',
            'publicContent' => ['title' => $company->name, 'intro' => $short !== $body ? $short : '', 'body' => $body,
                'employer' => $content->present($company), 'breadcrumbs' => $breadcrumbs, 'jobs' => $jobs->items(), 'pagination' => $jobs, 'path' => $path],
        ])->header('Cache-Control', 'private, no-store');
    }
}
