<?php

namespace App\Services\Seo\Indexing;

use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\PublicSeoPaths;

final class SearchConsoleProperty
{
    public function configured(): ?string
    {
        $property = config('seo-indexing.search_console_property');
        if (is_string($property) && str_starts_with($property, 'sc-domain:')) {
            $host = substr($property, strlen('sc-domain:'));

            return str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                && ! str_ends_with($host, '.') ? $property : null;
        }

        return self::httpsSite($property);
    }

    public function permitsInspection(string $url, ?string $property): bool
    {
        $site = $this->site();
        $parts = self::httpsParts($url);
        if ($site === null || $parts === null || ! self::insidePrefix($parts, parse_url($site))) {
            return false;
        }

        $sitePath = rtrim(parse_url($site, PHP_URL_PATH) ?? '', '/');
        $publicPath = substr($parts['path'] ?? '/', strlen($sitePath)) ?: '/';
        if (! PublicSeoPaths::supports($publicPath) || ! self::publicQuery($parts['query'] ?? null)) {
            return false;
        }

        return $property === null || self::insideProperty($parts, $property);
    }

    public function site(): ?string
    {
        return self::httpsSite(config('seo-indexing.site_url'));
    }

    public function containsSiteUrl(mixed $url): bool
    {
        $site = $this->site();
        $parts = self::httpsParts($url);

        return $site !== null && $parts !== null && self::insidePrefix($parts, parse_url($site));
    }

    private static function insideProperty(array $parts, string $property): bool
    {
        if (str_starts_with($property, 'sc-domain:')) {
            $domain = strtolower(substr($property, strlen('sc-domain:')));
            $host = strtolower($parts['host']);

            return $host === $domain || str_ends_with($host, '.'.$domain);
        }

        return self::insidePrefix($parts, parse_url($property));
    }

    public static function httpsSite(mixed $value): ?string
    {
        $parts = self::httpsParts($value);

        return $parts !== null && ! array_key_exists('query', $parts) ? $value : null;
    }

    private static function httpsParts(mixed $url): ?array
    {
        if (! is_string($url) || strlen($url) > 2048 || preg_match('~[\x00-\x20\x7f\\\\]~', $url)
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])
            || array_intersect(['user', 'pass', 'fragment'], array_keys($parts)) !== []) {
            return null;
        }
        $path = $parts['path'] ?? '/';

        return preg_match('~(?:^|/)\.{1,2}(?:/|$)|%|//~D', $path) ? null : $parts;
    }

    private static function insidePrefix(array $url, array $prefix): bool
    {
        if (strcasecmp($url['host'], $prefix['host']) !== 0 || ($url['port'] ?? 443) !== ($prefix['port'] ?? 443)) {
            return false;
        }

        $path = $url['path'] ?? '/';
        $base = $prefix['path'] ?? '/';

        return $path === $base || str_starts_with($path, rtrim($base, '/').'/');
    }

    private static function publicQuery(?string $query): bool
    {
        if ($query === null) {
            return true;
        }
        $pairs = explode('&', $query);
        if (count($pairs) > 2) {
            return false;
        }
        $allowed = ['lang' => ManagedLanguage::CODE, 'page' => '[1-9][0-9]{0,8}'];
        foreach ($pairs as $pair) {
            [$key, $value] = explode('=', $pair, 2) + ['', ''];
            if (! isset($allowed[$key]) || ! preg_match('~\A(?:'.$allowed[$key].')\z~D', $value)) {
                return false;
            }
            unset($allowed[$key]);
        }

        return true;
    }
}
