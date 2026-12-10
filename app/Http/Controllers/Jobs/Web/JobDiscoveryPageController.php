<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Http\Resources\Jobs\JobDiscoveryResource;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class JobDiscoveryPageController
{
    public function __invoke(
        Request $request,
        PublicJobDiscovery $discovery,
        ManagedLanguage $languages,
        ?JobDiscoveryKind $kind = null,
        ?int $entry = null,
    ): Response {
        $geographic = $request->routeIs('web.discovery.geography');
        if ($kind !== null && $entry === null) {
            return response()->view('app', ['noIndex' => true], 404);
        }
        $kind ??= $geographic ? JobDiscoveryKind::Countries : JobDiscoveryKind::Categories;
        abort_if($kind->belongsToGeography() !== $geographic, 404);

        try {
            $context = $discovery->context($kind, $entry);
            [$hierarchy] = $context;
        } catch (NotFoundHttpException) {
            return response()->view('app', ['noIndex' => true], 404);
        }

        $locale = app()->getLocale();
        $node = end($hierarchy);
        $metadata = $node === false ? null : JobDiscoveryResource::node($kind, $node['entry'], $locale);
        $title = $metadata === null
            ? ($geographic ? __('seo.discovery.locations') : __('seo.discovery.categories'))
            : $metadata['name'];
        $description = $metadata['description'] ?? null;
        $params = $entry === null ? [] : ['kind' => $kind->value, 'entry' => $entry];
        $route = $geographic ? 'web.discovery.geography' : 'web.discovery.taxonomy';
        $pageQuery = $request->query->all()['page'] ?? null;
        $firstPage = $pageQuery === null || $pageQuery === '1';
        $indexable = $firstPage && $discovery->hasContent($kind, $context);

        return response()->view('app', [
            'pageTitle' => __('seo.jobs.title', ['title' => $title, 'site' => config('app.name')]),
            'pageDescription' => $description ? Str::limit(Str::squish(strip_tags($description)), 155)
                : __('seo.discovery.description', ['name' => $title]),
            'noIndex' => ! $indexable,
            'canonicalUrl' => $indexable ? route($route, [...$params, 'lang' => $locale]) : null,
            'alternateLocales' => ! $indexable ? [] : [
                ...$languages->activeLanguages()->pluck('code')->mapWithKeys(fn (string $code) => [
                    $code => route($route, [...$params, 'lang' => $code]),
                ])->all(),
                'x-default' => route($route, $params),
            ],
        ]);
    }
}
