<?php

namespace App\Support;

/** Translate browser-facing page addresses without changing route names or API contracts. */
final class PageAddress
{
    private const CONTINUATIONS = ['/email/verify', '/email/verified', '/login', '/register', '/register/candidate', '/register/employer', '/forgot-password'];

    private const RESERVED_KEYS = [
        '__proto__', 'prototype', 'constructor', 'hasOwnProperty', 'propertyIsEnumerable', 'isPrototypeOf',
        'toString', 'valueOf', 'toLocaleString', '__defineGetter__', '__defineSetter__', '__lookupGetter__', '__lookupSetter__',
    ];

    public static function encode(string $url): string
    {
        if (! str_contains(explode('#', $url, 2)[0], '?')) {
            return $url;
        }

        $parts = self::parts(self::decode($url));
        if ($parts === null) {
            return $url;
        }

        [$origin, $path, $query, $fragment] = $parts;
        if (! self::isPage($path) || str_contains($path, '/_/')) {
            return $url;
        }

        $pairs = array_filter(explode('&', $query), static fn (string $pair) => $pair !== '');
        if (! $pairs) {
            return $origin.$path.$fragment;
        }
        $segments = [];
        foreach ($pairs as $pair) {
            [$key, $value] = explode('=', $pair, 2) + [1 => ''];
            $key = urldecode($key);
            $value = urldecode($value);
            if (! self::valid($key, $value)) {
                return $url;
            }

            if (count($pairs) === 1 && in_array($path, self::CONTINUATIONS, true)
                && in_array($key, ['next', 'redirect'], true) && self::simpleTarget($value)) {
                return $origin.$path.'/'.$key.$value.$fragment;
            }

            $segments[] = self::segment($key);
            $segments[] = self::segment($value);
        }

        return $origin.rtrim($path, '/').'/_/'.implode('/', $segments).$fragment;
    }

    public static function decode(string $url): string
    {
        if (! str_contains($url, '/_/') && ! str_contains($url, '/next/') && ! str_contains($url, '/redirect/')) {
            return $url;
        }

        $parts = self::parts($url);
        if ($parts === null) {
            return $url;
        }

        [$origin, $path, $query, $fragment] = $parts;
        if (str_contains($path, '/_/')) {
            [$path, $tail] = explode('/_/', $path, 2);
            $path = $path ?: '/';
            $parameters = self::parameters($tail);
            if ($parameters === null || ! self::isPage($path)) {
                return $url;
            }
        } elseif (preg_match('#^(.+?)/(next|redirect)(/.+)$#D', $path, $match)
            && in_array($match[1], self::CONTINUATIONS, true) && self::simpleTarget($match[3])) {
            $path = $match[1];
            $parameters = $match[2].'='.rawurlencode($match[3]);
        } else {
            return $url;
        }

        return $origin.$path.'?'.$parameters.($query === '' ? '' : '&'.$query).$fragment;
    }

    /** @return array{string, string, string, string}|null */
    private static function parts(string $url): ?array
    {
        if (! preg_match('~^(https?://[^/?#]+)?(/[^?#]*)?(?:\?([^#]*))?(#.*)?$~iD', $url, $parts)) {
            return null;
        }
        $origin = $parts[1] ?? '';
        $path = $parts[2] ?? '';
        if ($origin !== '' && ! in_array($origin, [rtrim((string) config('app.url'), '/'), rtrim((string) config('app.frontend_url'), '/')], true)) {
            return null;
        }
        if (($origin === '' && $path === '') || str_contains($path, '//') || str_contains($path, '\\')) {
            return null;
        }

        return [$origin, $path ?: '/', $parts[3] ?? '', $parts[4] ?? ''];
    }

    private static function isPage(string $path): bool
    {
        return ! preg_match('#^/(?:api|sanctum|storage|build|pwa|mobile-app/download|seo/social|sitemaps|up)(?:/|$)|\.(?:avif|css|gif|ico|jpe?g|js|json|map|mjs|png|svg|txt|webmanifest|webp|woff2?|xml|apk|pdf)$#iD', rawurldecode($path));
    }

    private static function simpleTarget(string $target): bool
    {
        return preg_match('#^(?:/[A-Za-z0-9_-]+)+$#D', $target) && ! str_contains($target.'/', '/_/');
    }

    private static function valid(string $key, string $value): bool
    {
        return $key !== '' && ! in_array($key, self::RESERVED_KEYS, true)
            && preg_match('/\p{Cc}/u', $key) === 0 && preg_match('/\p{Cc}/u', $value) === 0;
    }

    private static function segment(string $value): string
    {
        return match ($value) {
            '' => '~',
            '.' => '~2E',
            '..' => '~2E~2E',
            default => str_replace(['~', '%2F', '%5C'], ['~7E', '~2F', '~5C'], rawurlencode($value)),
        };
    }

    /** Keep repeated keys and their order intact until PHP builds its native input bag. */
    private static function parameters(string $tail): ?string
    {
        $segments = explode('/', $tail);
        if (count($segments) % 2 !== 0) {
            return null;
        }

        $pairs = [];
        foreach (array_chunk($segments, 2) as [$key, $value]) {
            $key = self::unpack($key);
            $value = self::unpack($value);
            if ($key === null || $value === null || ! self::valid($key, $value)) {
                return null;
            }
            $pairs[] = rawurlencode($key).'='.rawurlencode($value);
        }

        return implode('&', $pairs);
    }

    private static function unpack(string $segment): ?string
    {
        if ($segment === '~') {
            return '';
        }
        if (preg_match('/^(?:~2E){1,2}$/iD', $segment)) {
            return str_repeat('.', intdiv(strlen($segment), 3));
        }
        if (in_array($segment, ['', '.', '..'], true)
            || preg_match('/[^a-z0-9._%~\x80-\xff-]|%(?![0-9a-f]{2})|%(?:2f|5c)|~(?!(?:2f|5c|7e))/i', $segment)) {
            return null;
        }

        return rawurldecode(str_replace('~', '%', $segment));
    }
}
