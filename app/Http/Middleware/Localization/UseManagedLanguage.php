<?php

namespace App\Http\Middleware\Localization;

use App\Services\Localization\ManagedLanguage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Request as NegotiationRequest;
use Symfony\Component\HttpFoundation\Response;

final class UseManagedLanguage
{
    public function __construct(private readonly ManagedLanguage $languages) {}

    public function handle(Request $request, Closure $next): Response
    {
        $supported = DB::table('managed_languages')->where('active', true)
            ->orderByDesc('is_default')->orderBy('code')->pluck('code')->all();
        $previous = app()->getLocale();
        $locale = $this->preferredLanguage($request, $supported) ?? $previous;
        app()->setLocale($locale);

        $entries = [];
        try {
            $entries = $this->languages->entries($this->languages->latest($locale));
            if ($entries !== []) {
                $groups = array_unique(array_map(fn (string $key): string => Str::before($key, '.'), array_keys($entries)));
                foreach ($groups as $group) {
                    Lang::load('*', $group, $locale);
                }
                Lang::addLines($entries, $locale);
            }

            $response = $next($request);
            if (! $response->headers->has('Content-Language')) {
                $response->headers->set('Content-Language', $locale);
            }
            $response->setVary('Accept-Language', false);

            return $response;
        } finally {
            if ($entries !== []) {
                // Discard the loaded catalog with this request's translation overrides.
                Lang::setLoaded([]);
            }
            app()->setLocale($previous);
        }
    }

    /** @param list<string> $supported */
    private function preferredLanguage(Request $request, array $supported): ?string
    {
        if ($supported === []) {
            return null;
        }

        $accepted = [];
        foreach (AcceptHeader::fromString($request->headers->get('Accept-Language'))->all() as $item) {
            if ($item->getQuality() > 0) {
                $accepted[] = $item->getValue();
            }
        }

        $negotiation = new NegotiationRequest(server: ['HTTP_ACCEPT_LANGUAGE' => implode(',', $accepted)]);
        $preferred = strtolower(str_replace('_', '-', $negotiation->getPreferredLanguage($supported) ?? ''));
        foreach ($supported as $locale) {
            if (strtolower($locale) === $preferred) {
                return $locale;
            }
        }

        return $supported[0];
    }
}
