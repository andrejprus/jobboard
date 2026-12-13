<?php

namespace App\Services\ContentManagement\Rendering;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use LogicException;
use NumberFormatter;

final class ViewHelpers
{
    /** @param list<mixed> $args */
    public function call(string $name, array $args): mixed
    {
        $first = $args[0] ?? null;
        $second = $args[1] ?? null;

        return match ($name) {
            'appName' => config('app.name'),
            'appUrl' => config('app.url'),
            'appLocale' => app()->getLocale(),
            'languageTag' => str_replace('_', '-', $first),
            'direction' => ManagedLanguage::direction($first),
            'languageName' => data_get(collect($first)->firstWhere('code', $second), 'native_name') ?: data_get(collect($first)->firstWhere('code', $second), 'name', ''),
            'guest' => auth()->guest(),
            'route' => route($first, $second ?? [], false),
            'routeIs' => request()->routeIs($first),
            'languageMenu' => request()->routeIs('web.discovery.*', 'web.public.*', 'web.jobs.*', 'web.info')
                || request()->is('login', 'register', 'register/candidate', 'register/employer', 'forgot-password'),
            'languageUrl' => url()->query(route(request()->route()->getName(), request()->route()->parameters(), false),
                [...($first ?? []), ...request()->only('page'), 'lang' => $second]),
            'linkTo' => empty($second) ? $first : $first.(str_contains($first, '?') ? '&' : '?').http_build_query($second),
            'query' => url()->query($first, $second),
            'pathOf' => parse_url($first, PHP_URL_PATH),
            'currentPath' => '/'.ltrim(request()->path(), '/'),
            'pageNumber' => $first?->currentPage(),
            'finalPage' => $first?->lastPage(),
            'pageUrl' => $this->pageUrl(...$args),
            'filled' => filled($first),
            'count' => count($first ?? []),
            'categoryIcon' => in_array($first, once(static fn () => require database_path('data/icons/reference-categories.php')), true)
                ? $first : 'category',
            'geographyKind' => JobDiscoveryKind::from($first)->belongsToGeography(),
            'plain' => PublicPage::plain($first),
            'lines' => nl2br(e($first), false),
            'startsWith' => str_starts_with($first, $second),
            'contains' => str_contains($first, $second),
            't' => __(...$args),
            'choice' => trans_choice(...$args),
            'interpolate' => strtr($first, $second),
            'formatNumber' => number_format(...$args),
            'localizedCount' => $first < 1000 || ! class_exists(NumberFormatter::class)
                ? (string) $first
                : (new NumberFormatter(app()->getLocale(), NumberFormatter::DECIMAL))->format($first),
            'longDate' => CarbonImmutable::parse($first)->locale(app()->getLocale())->isoFormat('LL'),
            'localTime' => $first->locale(app()->getLocale())->isoFormat('LLL'),
            'isoTime' => $first->toIso8601String(),
            'joinText' => implode($first, array_filter($second)),
            'payRange' => implode(' – ', array_unique(array_filter([$first, $second], 'is_numeric'))),
            'currentYear' => now()->year,
            'mailT' => $first->get($second, $args[2] ?? []),
            'mailText' => str_contains(view()->getFinder()->find('mail::layout'), DIRECTORY_SEPARATOR.'text'.DIRECTORY_SEPARATOR),
            'splitPosition' => explode(':position', $first),
            'documentStyles' => $this->documentStyles($first),
            'localAccess' => app()->environment(['local', 'testing']),
            'developmentSignIn' => app()->environment(['local', 'testing']) ? config('identity.development_sign_in') : null,
            'requestPath' => request()->getPathInfo(),
            'json' => new HtmlString(json_encode($first, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR)),
            'assets' => app(Vite::class)($first),
            default => throw new LogicException('Unknown view helper '.$name),
        };
    }

    private function documentStyles(string $sheet): HtmlString
    {
        $styles = File::json(resource_path('views/components/documents/styles.generated.json'), JSON_THROW_ON_ERROR);

        return new HtmlString(($sheet === 'mail' ? '' : $styles['base']).$styles[$sheet]);
    }

    private function pageUrl(string $path, array $query, int $number): string
    {
        $params = $number === 1 ? $query : [...$query, 'page' => $number];
        $suffix = preg_replace('/%5B[0-9]+%5D=/', '%5B%5D=', http_build_query($params, '', '&', PHP_QUERY_RFC3986));

        return $path.($suffix === '' ? '' : '?'.$suffix);
    }
}
