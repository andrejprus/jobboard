<?php

namespace App\Support;

use App\Http\Responses\LocalizedHttpError;
use App\Services\Seo\SeoService;
use App\Services\Seo\Social\SocialCardProbe;
use Illuminate\Http\Response;

final readonly class PublicPage
{
    public function __construct(private SeoService $seo) {}

    public function metadata(
        string $path,
        string $title,
        string $description,
        bool $indexable = true,
        bool $localized = true,
        int $page = 1,
        string $type = 'page',
        array $variables = [],
        array $breadcrumbs = [],
        array $schema = [],
        ?array $locales = null,
    ): array {
        return $this->seo->metadata($path, $title, $description, $indexable, $localized, $page, $type, $variables, $breadcrumbs, $schema, $locales)->toView();
    }

    public function localizedUrl(string $path, string $locale): string
    {
        return $this->seo->url($path, $locale);
    }

    public static function absoluteUrl(string $path): string
    {
        return rtrim(config('app.url'), '/').($path === '/' ? '' : $path);
    }

    public static function countryFlag(string $code): ?string
    {
        $code = strtolower($code);
        if (! preg_match('/^[a-z]{2}$/D', $code)) {
            return null;
        }
        $file = (glob(public_path('build/assets/flags/*/'.$code.'.svg')) ?: [])[0] ?? null;

        return $file ? '/build/assets/flags/'.basename(dirname($file)).'/'.$code.'.svg' : null;
    }

    public static function plain(?string $value): string
    {
        return trim(html_entity_decode(strip_tags($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function render(array $page, int $status = 200): Response
    {
        $directive = $page['robotsDirective'] ?? (($page['noIndex'] ?? false) ? 'noindex, follow' : null);
        $headers = $directive === null ? [] : ['X-Robots-Tag' => $directive];

        $probe = request()->attributes->get(SocialCardProbe::class);
        if ($probe instanceof SocialCardProbe) {
            $probe->card = $page['seoMetadata']->socialCard ?? null;

            return response('', $status, $headers);
        }

        if ($status >= 400) {
            return LocalizedHttpError::forPage(request(), response('', $status, ['Content-Type' => 'text/html; charset=UTF-8']));
        }

        return response()->view('app', $page, $status, $headers);
    }
}
