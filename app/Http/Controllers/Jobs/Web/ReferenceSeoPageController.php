<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Http\Requests\Support\PublicPageRequest;
use App\Queries\Seo\ReferenceSeoCatalog;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class ReferenceSeoPageController
{
    public function __invoke(PublicPageRequest $request, ReferenceSeoCatalog $catalog, PublicPage $seo, string $referenceKind, int $entry): Response
    {
        $skill = $referenceKind === 'skills' ? $catalog->skill($entry) : null;
        $position = $referenceKind === 'positions' ? $catalog->position($entry) : null;
        $reference = $position ?? $skill?->referenceEntry;
        if ($reference === null) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $locale = app()->getLocale();
        $path = route('web.public.reference', compact('referenceKind', 'entry'), absolute: false);
        $name = ReferenceCatalog::label($reference, $locale, fallbackName: $skill?->name);
        $body = PublicPage::plain(ReferenceCatalog::description($reference, $locale));
        $intro = __('seo.discovery.description', ['name' => $name]);
        $jobs = $skill ? $skill->jobs()->availableForDiscovery(true) : $catalog->positionJobs($position);
        $page = $jobs->with('company:id,name')->reorder()->orderByDesc('published_at')->paginate(10, page: $request->pageNumber());
        if (! $request->isValidPage($page->lastPage()) || ($page->isEmpty() && ($position === null || $body === ''))) {
            return PublicPage::render(['noIndex' => true], 404);
        }
        $breadcrumb = [
            ['title' => __('seo.pages.home_link'), 'url' => $seo->localizedUrl(route('web.public.home', absolute: false), $locale)],
            ['title' => __('seo.discovery.categories'), 'url' => $seo->localizedUrl(route('web.discovery.taxonomy', absolute: false), $locale)],
        ];
        if ($position !== null) {
            $breadcrumb[] = ['title' => ReferenceCatalog::label($position->parent, $locale), 'icon' => 'jobs',
                'url' => $seo->localizedUrl(route('web.discovery.taxonomy', ['kind' => 'professions', 'entry' => $position->parent->id], absolute: false), $locale)];
        }
        $hasOriginalCopy = $body !== '';
        $breadcrumb[] = ['title' => $name, 'icon' => $skill ? 'skills' : 'jobs', 'url' => $hasOriginalCopy ? PublicPage::absoluteUrl($path) : $seo->localizedUrl($path, $locale)];

        return PublicPage::render([
            ...$seo->metadata($path, $name, $body ?: $intro, ! $request->isSearchVariant() && $page->isNotEmpty(),
                localized: ! $hasOriginalCopy, page: $request->pageNumber(), type: 'discovery',
                variables: ['specialization' => $position !== null ? $name : null, 'jobs_count' => $page->total()], breadcrumbs: $breadcrumb),
            'staticPublicPage' => true,
            'publicContent' => ['title' => $name, 'intro' => $intro, 'body' => $body, 'jobs' => $page->items(),
                'pagination' => $page, 'path' => $path, 'breadcrumbs' => $breadcrumb],
        ]);
    }
}
