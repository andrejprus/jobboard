<?php

namespace App\Http\Middleware\Seo;

use App\Enums\Seo\SeoRedirectStatus;
use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\PublicSeoPaths;
use App\Services\Seo\SeoConfiguration;
use App\Support\PageAddress;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ApplySeoRedirect
{
    public function __construct(
        private SeoConfiguration $configuration,
        private ManagedLanguage $languages,
        private PublicSeoPaths $paths,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();
        if (! $request->isMethodSafe() || ! PublicSeoPaths::supports($path)) {
            return $next($request);
        }
        $rule = $this->configuration->redirect($path);
        if ($rule === null || $rule->target_path === $path || ! PublicSeoPaths::supports($rule->target_path)
            || ! in_array($rule->status, SeoRedirectStatus::values(), true)
            || ! $this->paths->targetExists($rule->target_path)
            || $this->configuration->redirect($rule->target_path) !== null) {
            return $next($request);
        }
        $locale = $request->query->all()['lang'] ?? null;
        $query = is_string($locale) && $this->languages->activeLanguages()->pluck('code')->containsStrict($locale)
            ? '?'.http_build_query(['lang' => $locale])
            : '';

        return new RedirectResponse(PageAddress::encode($rule->target_path.$query), $rule->status);
    }
}
