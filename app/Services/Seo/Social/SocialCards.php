<?php

namespace App\Services\Seo\Social;

use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;
use Locale;

final readonly class SocialCards
{
    public function __construct(private SocialCardRenderer $renderer, private Cache $cache) {}

    /** @param array<string, scalar|null> $variables */
    public function describe(string $path, string $locale, string $brand, array $variables): ?SocialCard
    {
        $template = SocialCard::templateFor($path);
        if ($template === null || ! $this->available() || ! $this->fontSupports($locale)
            || ($template === 'job' && ($variables['_social_eligible'] ?? false) !== true)) {
            return null;
        }

        $section = match ($template) {
            'job' => __('seo.pages.jobs_title'),
            'company' => __('seo.pages.companies_title'),
            'taxonomy' => __('seo.discovery.categories'),
            'geography' => __('seo.discovery.locations'),
        };
        $heading = match ($template) {
            'job' => $variables['job_title'] ?? '',
            'company' => $variables['company_name'] ?? '',
            default => $variables['page_title'] ?? '',
        };
        $subtitle = match ($template) {
            'job' => implode(' · ', array_unique(array_filter([$variables['company_name'] ?? null, $variables['_social_location'] ?? null]))),
            default => '',
        };

        return new SocialCard(
            $path, $locale, $template, $this->text($brand, 48), $heading === $section ? '' : $this->text($section, 64), $this->text($heading, 180),
            $this->text($subtitle, 115), $this->text($template === 'job' ? ($variables['_social_salary'] ?? null) : null, 90),
        );
    }

    public function url(SocialCard $card): string
    {
        $fingerprint = $card->fingerprint();
        $parameters = [
            'fingerprint' => $fingerprint,
            'path' => $card->path,
            'lang' => $card->locale,
            'signature' => $this->signature($card->path, $card->locale, $fingerprint),
        ];

        return PublicPage::absoluteUrl(route('web.seo.social-card', $parameters, absolute: false));
    }

    public function allows(string $fingerprint, mixed $path, mixed $locale, mixed $signature): bool
    {
        return $this->available()
            && is_string($path) && SocialCard::templateFor($path) !== null
            && is_string($locale) && strlen($locale) <= ManagedLanguage::MAX_CODE_LENGTH
            && preg_match('/\A'.ManagedLanguage::CODE.'\z/D', $locale)
            && is_string($signature) && hash_equals($this->signature($path, $locale, $fingerprint), $signature);
    }

    public function png(SocialCard $card): ?string
    {
        $key = $this->cacheKey($card->path, $card->locale);
        $fingerprint = $card->fingerprint();
        $encoded = $this->cachedImage($key, $fingerprint);
        if ($encoded !== null && ($png = base64_decode($encoded, true)) !== false) {
            return $png;
        }

        $png = $this->renderer->png($card);
        if ($png !== null) {
            $this->cache->put($key, ['fingerprint' => $fingerprint, 'png' => base64_encode($png)], now()->addDays(7));
        }

        return $png;
    }

    public function discard(string $path, string $locale, string $fingerprint): void
    {
        $key = $this->cacheKey($path, $locale);
        if ($this->cachedImage($key, $fingerprint) !== null) {
            $this->cache->forget($key);
        }
    }

    private function cacheKey(string $path, string $locale): string
    {
        return 'seo.social.source.'.hash('sha256', $path."\n".$locale);
    }

    private function cachedImage(string $key, string $fingerprint): ?string
    {
        $entry = $this->cache->get($key);

        return is_array($entry) && ($entry['fingerprint'] ?? null) === $fingerprint && is_string($entry['png'] ?? null)
            ? $entry['png']
            : null;
    }

    private function available(): bool
    {
        return config('seo-social.enabled') && filled(config('app.key')) && $this->renderer->available();
    }

    private function fontSupports(string $locale): bool
    {
        $likely = Locale::addLikelySubtags($locale);

        return is_string($likely) && in_array(Locale::getScript($likely), ['Latn', 'Cyrl', 'Grek'], true);
    }

    private function signature(string $path, string $locale, string $fingerprint): string
    {
        return hash_hmac('sha256', implode("\n", ['jobboard.seo.social-card', $path, $locale, $fingerprint]), (string) config('app.key'));
    }

    private function text(mixed $value, int $limit): string
    {
        return Str::limit(Str::squish(PublicPage::plain(is_scalar($value) ? (string) $value : null)), $limit, '…');
    }
}
