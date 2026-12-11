<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Http\Requests\Support\PublicPageRequest;
use App\Http\Resources\Jobs\JobDiscoveryResource;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Queries\Seo\ReferenceSeoCatalog;
use App\Support\PublicPage;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class JobDiscoveryPageController
{
    public function __invoke(
        PublicPageRequest $request,
        PublicJobDiscovery $discovery,
        PublicPage $seo,
        ReferenceSeoCatalog $references,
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
        $root = $geographic ? '/job-locations' : '/job-categories';
        $path = $entry === null ? $root : $root.'/'.$kind->value.'/'.$entry;
        $page = $discovery->page($kind, $context, $request->pageNumber(), indexableOnly: true);
        if (! $request->isValidPage($page['last_page'])) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $hasIndexableContent = $entry === null ? $page['children'] !== [] && ! $page['directory_only'] : $page['jobs_count'] > 0;
        $indexable = ! $request->isSearchVariant() && $hasIndexableContent && ($page['page'] === 1 || ! $page['directory_only']);
        $nodes = [];
        foreach ($page['children'] as $child) {
            $childKind = isset($child->kind) ? JobDiscoveryKind::from($child->kind) : $page['children_kind'];
            $nodes[] = JobDiscoveryResource::node($childKind, $child, $locale);
        }
        foreach ($page['cities'] as $city) {
            $nodes[] = JobDiscoveryResource::node(JobDiscoveryKind::Cities, $city, $locale);
        }
        $description = PublicPage::plain($description) ?: __('seo.discovery.description', ['name' => $contextTitle]);
        $related = $kind === JobDiscoveryKind::Professions && $entry !== null ? $references->relatedPositions($entry, $locale) : [];
        $breadcrumbs = [['title' => __('seo.pages.home_title'), 'url' => $seo->localizedUrl('/', $locale)]];
        $breadcrumbs[] = ['title' => $geographic ? __('seo.discovery.locations') : __('seo.discovery.categories'), 'url' => $seo->localizedUrl($root, $locale)];
        $variables = ['location' => $geographic ? $title : '', 'jobs_count' => $page['jobs_count'], 'count' => $page['jobs_count']];
        foreach ($hierarchy as $ancestor) {
            $item = JobDiscoveryResource::node($ancestor['kind'], $ancestor['entry'], $locale);
            $breadcrumbs[] = ['title' => $item['name'], 'url' => $seo->localizedUrl($root.'/'.$item['kind'].'/'.$item['id'], $locale)];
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
            'publicEntry' => 'resources/js/modules/jobs/pages/JobDiscoveryView.vue',
            'publicContent' => ['title' => $title, 'intro' => $description, 'root' => $root, 'nodes' => $nodes,
                'jobs' => $page['latest_jobs'], 'page' => $page['page'], 'lastPage' => $page['last_page'], 'path' => $path,
                'breadcrumbs' => $breadcrumbs, 'links' => $related, 'searchPath' => $geographic ? url()->query('/jobs', $page['jobs_count'] ? $page['filters'] : []) : null],
        ]);
    }
}
