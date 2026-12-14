<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Http\Requests\Support\PublicPageRequest;
use App\Http\Resources\Jobs\JobDiscoveryResource;
use App\Http\Resources\Jobs\PartnerVacancyResource;
use App\Http\Resources\Jobs\UztVacancyResource;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Queries\JobCategories\OccupationRecommendations;
use App\Queries\JobCategories\PublicTaxonomy;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Queries\Seo\ReferenceSeoCatalog;
use App\Services\JobCategories\OccupationPaths;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class JobDiscoveryPageController
{
    public function __invoke(
        PublicPageRequest $request,
        PublicJobDiscovery $discovery,
        PublicPage $seo,
        ReferenceSeoCatalog $references,
        PublicTaxonomy $taxonomy,
        OccupationRecommendations $recommendations,
        ManagedLanguage $languages,
        ?JobDiscoveryKind $kind = null,
        ?int $entry = null,
    ): Response {
        $geographic = $request->routeIs('web.discovery.geography');
        if ($kind !== null && $entry === null) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $kind ??= $geographic ? JobDiscoveryKind::Countries : JobDiscoveryKind::Categories;
        abort_if($kind->belongsToGeography() !== $geographic, 404);

        try {
            $context = $discovery->context($kind, $entry);
            [$hierarchy] = $context;
        } catch (NotFoundHttpException) {
            return PublicPage::render(['noIndex' => true], 404);
        }

        $locale = app()->getLocale();
        $node = end($hierarchy);
        $metadata = $node === false ? null : JobDiscoveryResource::node($kind, $node['entry'], $locale);
        $title = $metadata === null
            ? ($geographic ? __('seo.discovery.locations') : __('seo.discovery.categories'))
            : $metadata['name'];
        $description = $metadata['description'] ?? null;
        $contextTitle = $metadata === null ? $title : implode(', ', array_reverse(array_map(
            fn (array $ancestor): string => JobDiscoveryResource::node($ancestor['kind'], $ancestor['entry'], $locale)['name'],
            $hierarchy,
        )));
        $root = $kind->pagePath();
        $path = $kind->pagePath($entry);
        $continuous = $geographic && ($entry === null || $kind === JobDiscoveryKind::Regions);
        if ($continuous && $request->pageNumber() > 1) {
            return response('', 301, ['Location' => $seo->localizedUrl($path, $locale)]);
        }
        $page = $discovery->page($kind, $context, $request->pageNumber(), indexableOnly: true, directory: $continuous);
        if (! $request->isValidPage($page['last_page'])) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $hasIndexableContent = $entry === null ? $page['children'] !== [] && ! $page['directory_only'] : $page['jobs_count'] > 0;
        $indexable = ! $request->isSearchVariant() && $hasIndexableContent && ($page['page'] === 1 || ! $page['directory_only']);
        $initial = $continuous && ! $request->user() ? (new JobDiscoveryResource($page))->resolve($request) : null;
        $nodes = [];
        foreach ($page['children'] as $index => $child) {
            $childKind = isset($child->kind) ? JobDiscoveryKind::from($child->kind) : $page['children_kind'];
            $item = $initial['children'][$index] ?? JobDiscoveryResource::node($childKind, $child, $locale);
            $nodes[] = [...$item, 'url' => $childKind->pagePath($child->id)];
        }
        foreach ($page['cities'] as $city) {
            $nodes[] = [...JobDiscoveryResource::node(JobDiscoveryKind::Cities, $city, $locale), 'url' => JobDiscoveryKind::Cities->pagePath($city->id)];
        }
        if ($geographic && $kind !== JobDiscoveryKind::Regions) {
            $flags = [];
            foreach ($nodes as $index => $location) {
                $code = $location['country_code'] ?? $page['filters']['country_code'] ?? '';
                $nodes[$index]['flag'] = $flags[$code] ??= PublicPage::countryFlag($code);
            }
        }
        $letters = $kind === JobDiscoveryKind::Regions ? JobDiscoveryResource::letterGroups($nodes, $locale) : [];
        $description = PublicPage::plain($description) ?: __('seo.discovery.description', ['name' => $contextTitle]);
        $profile = $kind === JobDiscoveryKind::Professions && $entry !== null
            ? $this->occupationProfile($taxonomy, $recommendations, $references, $entry, $locale)
            : [];
        $popular = $page['popular_professions'] instanceof Collection
            ? $page['popular_professions']->map(static fn (ReferenceEntry $profession): array => [
                'title' => ReferenceCatalog::label($profession, $locale),
                'path' => JobDiscoveryKind::Professions->pagePath($profession->id),
            ])->all() : [];
        $labels = $languages->publishedPageEntries($locale, ['navigation', 'jobs']);
        $breadcrumbs = [['title' => $labels['navigation.public.home'], 'url' => $seo->localizedUrl(route('web.public.home', absolute: false), $locale)]];
        $breadcrumbs[] = ['title' => $labels[$geographic ? 'jobs.discovery.locations' : 'jobs.discovery.categories'], 'icon' => $geographic ? 'location' : 'category', 'url' => $seo->localizedUrl($root, $locale)];
        $variables = ['location' => $geographic ? $title : '', 'jobs_count' => $page['jobs_count'], 'count' => $page['jobs_count']];
        foreach ($hierarchy as $ancestor) {
            $item = JobDiscoveryResource::node($ancestor['kind'], $ancestor['entry'], $locale);
            $breadcrumbs[] = [
                'title' => $item['name'],
                'url' => $seo->localizedUrl($ancestor['kind']->pagePath($item['id']), $locale),
                'flag' => $ancestor['kind'] === JobDiscoveryKind::Countries ? PublicPage::countryFlag($item['country_code']) : null,
                'icon' => $ancestor['kind']->breadcrumbIcon(),
            ];
            $token = match ($ancestor['kind']) {
                JobDiscoveryKind::Categories => 'category',
                JobDiscoveryKind::Subcategories => 'subcategory',
                JobDiscoveryKind::Professions => 'profession',
                JobDiscoveryKind::Countries => 'country',
                JobDiscoveryKind::Regions => 'region',
                JobDiscoveryKind::Cities => 'city',
            };
            $variables[$token] = $item['name'];
        }
        $variables['profession_name'] = $variables['profession'] ?? null;

        return PublicPage::render([
            ...$seo->metadata($path, $contextTitle, $description, $indexable, page: $request->pageNumber(), type: 'discovery',
                variables: $variables,
                breadcrumbs: $breadcrumbs),
            'directoryBootstrap' => $initial,
            'publicEntry' => 'resources/js/modules/jobs/pages/JobDiscoveryView.vue',
            'publicRoute' => $geographic ? 'job-locations' : 'job-categories',
            'publicContent' => ['title' => $title, 'intro' => $description, 'nodes' => $nodes,
                'locationCategories' => $initial['categories'] ?? collect($page['categories'])
                    ->map(static fn (Category $category): array => JobDiscoveryResource::node(JobDiscoveryKind::Categories, $category, $locale))
                    ->values()->all(),
                'letters' => $letters, 'directoryFlag' => $letters ? PublicPage::countryFlag($page['filters']['country_code']) : null,
                'uzt' => UztVacancyResource::collection($page['uzt']?->getCollection() ?? collect())->resolve($request),
                'partners' => PartnerVacancyResource::collection($page['partners']?->getCollection() ?? collect())->resolve($request),
                'jobs' => $page['latest_jobs'], 'companies' => $page['companies'], 'page' => $page['page'], 'lastPage' => $page['last_page'], 'path' => $path,
                'breadcrumbs' => $breadcrumbs, 'popularProfessions' => $popular, ...$profile,
                'searchPath' => $geographic || ! empty($page['filters'])
                    ? route('web.public.jobs', $page['filters'])
                    : null],
        ]);
    }

    private function occupationProfile(PublicTaxonomy $taxonomy, OccupationRecommendations $recommendations, ReferenceSeoCatalog $references, int $id, string $locale): array
    {
        $profession = $taxonomy->profession($id, $locale);
        $label = static fn (ReferenceEntry $entry): string => ReferenceCatalog::label($entry, $locale);
        $suggestions = $recommendations->forProfession($id, locale: $locale);
        $sections = [];
        foreach (['aliases', 'essential_skills', 'optional_skills', 'certifications'] as $group) {
            $items = $group === 'aliases'
                ? $profession->synonyms->pluck('name')->reject(static fn (string $name): bool => $name === $label($profession))
                : $suggestions[$group]->map($label);
            $sections[] = ['label' => __('seo.discovery.'.$group), 'items' => $items->unique()->take(12)->values()->all()];
        }
        $paths = array_map(static fn (array $path): array => [
            'title' => implode(' / ', array_filter([$path['category_name'], $path['subcategory_name']])),
            'path' => $path['subcategory_id'] === null ? JobDiscoveryKind::Categories->pagePath($path['category_id'])
                : JobDiscoveryKind::Subcategories->pagePath($path['subcategory_id']),
        ], array_slice(OccupationPaths::for($profession, $locale), 0, 12));
        $related = $taxonomy->related($id, 'related', $locale, 12, 1, null, null)->getCollection()
            ->map(static fn (ReferenceEntry $role): array => [
                'title' => $label($role), 'path' => JobDiscoveryKind::Professions->pagePath($role->id),
            ])->all();

        return [
            'sections' => array_filter($sections, static fn (array $section): bool => $section['items'] !== []),
            'links' => [...$paths, ...$references->relatedPositions($id, $locale), ...$related],
        ];
    }
}
