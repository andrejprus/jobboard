<?php

namespace App\Http\Middleware\Localization;

use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\PublishedTranslationLoader;
use App\Services\Localization\TranslationAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

final class UseManagedLanguage
{
    public function __construct(private readonly ManagedLanguage $languages) {}

    public function handle(Request $request, Closure $next): Response
    {
        $supported = $this->languages->activeLanguages()->pluck('code')->all();
        $default = $supported[0] ?? null;
        $previous = app()->getLocale();
        $requested = $request->routeIs('web.discovery.*', 'web.public.*', 'web.jobs.*', 'web.info', 'web.workspace', 'web.candidates.show', 'web.email.verified', 'password.reset') ? $request->query->all()['lang'] ?? null : null;
        $locale = in_array($requested, $supported, true) ? $requested : ($this->preferredLanguage($request, $supported) ?? $previous);
        $overrides = $this->languages->publicOverrides($this->languages->fallbacks($locale, $default));
        app()->setLocale($locale);
        $request->attributes->set('api_locale', $locale);

        try {
            $this->languages->configureTranslator(app('translator'), $locale, $default, $overrides);

            $response = $next($request);
            if (! $response->headers->has('Content-Language')) {
                $response->headers->set('Content-Language', $locale);
            }
            $response->setVary('Accept-Language', false);

            return $response;
        } finally {
            Lang::setLoaded([]);
            $this->languages->clearFallbackCache();
            app(PublishedTranslationLoader::class)->clear();
            app(TranslationAccess::class)->clear();
            Lang::determineLocalesUsing(static fn (array $locales): array => $locales);
            app()->setLocale($previous);
        }
    }

    /** @param list<string> $supported */
    private function preferredLanguage(Request $request, array $supported): ?string
    {
        $available = array_combine(array_map(strtolower(...), $supported), $supported);
        foreach (AcceptHeader::fromString($request->headers->get('Accept-Language'))->all() as $item) {
            if ($item->getQuality() <= 0) {
                continue;
            }
            $range = strtolower(str_replace('_', '-', $item->getValue()));
            if ($range === '*') {
                break;
            }
            if (! preg_match('/\A[a-z0-9]{1,8}(?:-[a-z0-9]{1,8}){0,8}\z/', $range)) {
                continue;
            }
            while ($range !== '') {
                if (isset($available[$range])) {
                    return $available[$range];
                }
                foreach ($available as $normalized => $locale) {
                    if (str_starts_with($normalized, $range.'-')) {
                        return $locale;
                    }
                }

                $range = str_contains($range, '-') ? Str::beforeLast($range, '-') : '';
            }
        }

        return $supported[0] ?? null;
    }
}
