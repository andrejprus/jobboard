<?php

namespace App\Services\Seo\Indexing;

use Carbon\CarbonImmutable;

final class SearchConsoleResponse
{
    public const ROW_LIMIT = 100;

    public static function report(string $status, array $rows = [], ?string $start = null, ?string $end = null): array
    {
        return ['status' => $status, 'start_date' => $start, 'end_date' => $end, 'rows' => $rows];
    }

    public static function analytics(mixed $rows, bool $bing = false): ?array
    {
        return self::rows($rows, static function (array $row) use ($bing): ?array {
            $keys = $row['keys'] ?? null;
            $value = self::label($bing ? ($row['Query'] ?? null) : (is_array($keys) && count($keys) === 1 ? ($keys[0] ?? null) : null));
            $clicks = self::count($row[$bing ? 'Clicks' : 'clicks'] ?? null);
            $impressions = self::count($row[$bing ? 'Impressions' : 'impressions'] ?? null);
            if ($value === null || $clicks === null || $impressions === null) {
                return null;
            }

            return [
                'value' => $value,
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => $bing ? ($impressions > 0 ? $clicks / $impressions : null) : self::number($row['ctr'] ?? null, 1),
                'position' => self::number($row[$bing ? 'AvgImpressionPosition' : 'position'] ?? null),
            ];
        });
    }

    public static function sitemaps(mixed $rows, bool $bing = false): ?array
    {
        return self::rows($rows, static function (array $row) use ($bing): ?array {
            $path = self::label($row[$bing ? 'Url' : 'path'] ?? null);
            if ($path === null) {
                return null;
            }

            return [
                'path' => $path,
                'last_submitted' => $bing ? self::bingDate($row['Submitted'] ?? null)?->toAtomString() : self::timestamp($row['lastSubmitted'] ?? null),
                'last_downloaded' => $bing ? self::bingDate($row['LastCrawled'] ?? null)?->toAtomString() : self::timestamp($row['lastDownloaded'] ?? null),
                'pending' => is_bool($row['isPending'] ?? null) ? $row['isPending'] : null,
                'provider_state' => $bing ? self::label($row['Status'] ?? null, 100) : null,
                'errors' => $bing ? null : self::count($row['errors'] ?? null),
                'warnings' => $bing ? null : self::count($row['warnings'] ?? null),
            ];
        });
    }

    public static function inspection(string $status, string $url, array $result = []): array
    {
        $fields = [
            'verdict' => 'verdict',
            'coverage_state' => 'coverageState',
            'indexing_state' => 'indexingState',
            'robots_state' => 'robotsTxtState',
            'fetch_state' => 'pageFetchState',
            'google_canonical' => 'googleCanonical',
            'user_canonical' => 'userCanonical',
        ];
        $values = [];
        foreach ($fields as $key => $field) {
            $values[$key] = self::label($result[$field] ?? null);
        }

        return [
            'status' => $status,
            'url' => $url,
            ...$values,
            'last_crawl' => self::timestamp($result['lastCrawlTime'] ?? null),
        ];
    }

    public static function count(mixed $value): ?int
    {
        if (is_float($value)) {
            return $value >= 0 && $value < PHP_INT_MAX && floor($value) === $value ? (int) $value : null;
        }
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $count = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        return $count === false ? null : $count;
    }

    public static function number(mixed $value, float $maximum = INF): ?float
    {
        return (is_float($value) || is_int($value)) && is_finite((float) $value) && $value >= 0 && $value <= $maximum
            ? (float) $value : null;
    }

    public static function bingDate(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('~\A/Date\((-?\d{1,15})([+-](?:0\d|1[0-4])[0-5]\d)?\)/\z~', $value, $matched) === 1
            ? CarbonImmutable::createFromTimestampMs((int) $matched[1], $matched[2] ?? 'America/Los_Angeles') : null;
    }

    private static function timestamp(mixed $value): ?string
    {
        return is_string($value)
            && preg_match('~\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:\d{2})\z~D', $value) === 1 ? $value : null;
    }

    private static function label(mixed $value, int $maximum = 2048): ?string
    {
        return is_string($value) && $value !== '' && strlen($value) <= $maximum && ! preg_match('~[\x00-\x1f\x7f]~', $value) ? $value : null;
    }

    private static function rows(mixed $rows, callable $convert): ?array
    {
        if (! is_array($rows) || ! array_is_list($rows)) {
            return null;
        }
        $converted = [];
        foreach (array_slice($rows, 0, self::ROW_LIMIT) as $row) {
            if (! is_array($row) || ($item = $convert($row)) === null) {
                return null;
            }
            $converted[] = $item;
        }

        return $converted;
    }
}
