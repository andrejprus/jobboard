<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Http\Requests\Support\PublicPageRequest;
use App\Queries\ContentManagement\PublicEditorial;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class EditorialPageController
{
    public function __invoke(PublicPageRequest $request, PublicEditorial $editorial, PublicPage $seo, string $collection, ?string $slug = null): Response
    {
        $locale = app()->getLocale();
        $path = route('web.public.editorial', compact('collection'), absolute: false);
        $title = __('seo.editorial.'.$collection);
        $descriptions = __('seo.editorial.description', ['section' => $title]);
        $query = $editorial->published($collection);
        if ($slug === null) {
            $locales = (clone $query)->distinct()->pluck('locale')->all();
            $page = $query->where('locale', $locale)->latest('published_at')->orderBy('slug')->paginate(15, page: $request->pageNumber());
            if ($page->isEmpty() || ! $request->isValidPage($page->lastPage())) {
                return PublicPage::render(['noIndex' => true], 404);
            }
            if ($request->pageNumber() > 1) {
                $locales = [$locale];
            }
            $links = collect($page->items())->map(fn ($record): array => [
                'title' => $record->title, 'path' => $editorial->url($collection, $record->slug),
            ])->all();

            return PublicPage::render([
                ...$seo->metadata($path, $title, $descriptions, ! $request->isSearchVariant(), page: $request->pageNumber(), type: 'editorial', locales: $locales),
                'staticPublicPage' => true,
                'publicContent' => ['title' => $title, 'intro' => $descriptions, 'links' => $links, 'pagination' => $page, 'path' => $path],
            ]);
        }

        $versions = $query->where('slug', $collection.'-'.$slug)->get()->keyBy('locale');
        $article = $versions->get($locale);
        if ($article === null || ! $request->isValidPage(1)) {
            return PublicPage::render(['noIndex' => true], 404);
        }

        $articlePath = $editorial->url($collection, $article->slug);
        $breadcrumbs = [
            ['title' => __('seo.pages.home_link'), 'url' => $seo->localizedUrl(route('web.public.home', absolute: false), $locale)],
            ['title' => $title, 'url' => $seo->localizedUrl($path, $locale)],
            ['title' => $article->title, 'url' => $seo->localizedUrl($articlePath, $locale)],
        ];
        $schema = [
            '@type' => $collection === 'blog' ? 'BlogPosting' : 'Article',
            'headline' => $article->title, 'datePublished' => $article->published_at->toAtomString(),
            'mainEntityOfPage' => $seo->localizedUrl($articlePath, $locale), 'inLanguage' => $locale,
        ];
        $body = $article->body_document === null ? '<p>'.nl2br(e($article->body), false).'</p>' : RichTextDocument::html($article->body_document);

        return PublicPage::render([
            ...$seo->metadata($articlePath, $article->title, $article->body, ! $request->isSearchVariant(), type: 'article',
                breadcrumbs: $breadcrumbs, schema: $schema, locales: $versions->keys()->all()),
            'staticPublicPage' => true,
            'publicContent' => ['title' => $article->title, 'bodyHtml' => $body, 'breadcrumbs' => $breadcrumbs],
        ]);
    }
}
