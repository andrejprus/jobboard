<?php

namespace App\Http\Controllers\Companies\Web;

use App\Http\Requests\Support\PublicPageRequest;
use App\Queries\Companies\CompanyCatalog;
use App\Services\Companies\PublicCompanyContent;
use App\Support\PublicPage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Response;

final class CompanyPageController
{
    public function index(PublicPageRequest $request, CompanyCatalog $companies, PublicPage $seo): Response
    {
        $variant = $request->isSearchVariant();
        $page = $variant ? null : $companies->paginate($request->pageNumber(), indexableOnly: true);
        if (! $request->isValidPage($page?->lastPage() ?? $request->pageNumber())) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $title = __('seo.pages.companies_title');
        $description = __('seo.pages.companies_description');

        return PublicPage::render([
            ...$seo->metadata('/companies', $title, $description, ! $variant, page: $request->pageNumber(), type: 'companies',
                variables: ['company_count' => $page?->total()]),
            'publicEntry' => 'resources/js/modules/companies/pages/CompanyIndexView.vue',
            'publicContent' => ['title' => $title, 'intro' => $description, 'companies' => $page?->items() ?? [],
                'pagination' => $page, 'path' => '/companies'],
        ]);
    }

    public function show(PublicPageRequest $request, string $slug, CompanyCatalog $companies, PublicPage $seo, PublicCompanyContent $content): Response
    {
        try {
            [$company, $jobs] = $companies->details($slug, $request->pageNumber());
        } catch (ModelNotFoundException) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        if (! $request->isValidPage($jobs->lastPage())) {
            return PublicPage::render(['noIndex' => true], 404);
        }

        $path = '/companies/'.rawurlencode($company->slug);
        $short = PublicPage::plain($company->publicProfile?->short_description);
        $body = PublicPage::plain($company->description) ?: PublicPage::plain($company->publicProfile?->history);
        $description = ($short ?: $body) ?: __('seo.pages.company_description', ['name' => $company->name]);
        $indexable = ! $request->isSearchVariant() && $company->user?->canBeIndexed() === true && ($jobs->total() > 0 || $short !== '' || $body !== '');
        $organization = ['@type' => 'Organization', 'name' => $company->name, 'url' => PublicPage::absoluteUrl($path)];

        return PublicPage::render([
            ...$seo->metadata($path, $company->name, $description, $indexable, localized: false,
                page: $request->pageNumber(), type: 'company', variables: [
                    'company' => $company->name, 'company_name' => $company->name, 'jobs_count' => $jobs->total(),
                ],
                schema: $organization),
            'publicEntry' => 'resources/js/modules/companies/pages/CompanyShow.vue',
            'publicContent' => ['title' => $company->name, 'intro' => $short !== $body ? $short : '', 'body' => $body,
                'employer' => $content->present($company), 'jobs' => $jobs->items(), 'pagination' => $jobs, 'path' => $path],
        ]);
    }
}
