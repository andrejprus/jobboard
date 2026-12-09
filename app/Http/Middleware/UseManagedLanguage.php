<?php

namespace App\Http\Middleware;

use App\Support\Admin\ManagedLanguage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpFoundation\Response;

final class UseManagedLanguage
{
    public function __construct(private readonly ManagedLanguage $languages) {}

    public function handle(Request $request, Closure $next): Response
    {
        $supported = DB::table('managed_languages')->where('active', true)
            ->orderByDesc('is_default')->orderBy('code')->pluck('code')->all();
        $previous = app()->getLocale();
        $locale = $request->getPreferredLanguage($supported) ?? $previous;
        app()->setLocale($locale);

        $entries = $this->languages->entries($this->languages->latest($locale));
        if ($entries !== []) {
            Lang::addLines($entries, $locale);
        }

        try {
            $response = $next($request);
            $response->headers->set('Content-Language', $locale);
            $response->setVary('Accept-Language', false);

            return $response;
        } finally {
            app()->setLocale($previous);
        }
    }
}
