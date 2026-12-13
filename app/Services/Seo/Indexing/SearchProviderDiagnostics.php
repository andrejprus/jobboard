<?php

namespace App\Services\Seo\Indexing;

use App\Enums\Seo\SearchConsoleReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final readonly class SearchProviderDiagnostics
{
    public const GOOGLE_URL = 'https://www.googleapis.com/webmasters/v3/sites/';

    public const INSPECTION_URL = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';

    public const BING_BASE_URL = 'https://ssl.bing.com/webmaster/api.svc/json/';

    public const BING_URL = self::BING_BASE_URL.'GetRankAndTrafficStats';

    private const PACIFIC = 'America/Los_Angeles';

    private const GOOGLE_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public function __construct(private GoogleServiceAccount $google, private SearchConsoleProperty $property) {}

    public function status(): array
    {
        return [
            'google_search_console' => $this->result($this->property->configured() !== null && $this->property->site() !== null
                && $this->google->configured(config('seo-indexing.search_console_credentials_file')) ? 'configured' : 'not_configured'),
            'bing_webmaster' => $this->result($this->bingSite() !== null && $this->bingKey() !== null ? 'configured' : 'not_configured'),
        ];
    }

    public function fetch(): array
    {
        return ['google_search_console' => $this->searchConsole(), 'bing_webmaster' => $this->bing()];
    }

    public function report(SearchConsoleReport $report): array
    {
        return [
            'report' => $report->value,
            'providers' => [
                'google_search_console' => $this->googleReport($report),
                'bing_webmaster' => $this->bingReport($report),
            ],
        ];
    }

    public function inspect(string $url, string $locale): array
    {
        $property = $this->property->configured();
        if (! $this->property->permitsInspection($url, $property)) {
            return SearchConsoleResponse::inspection('unavailable', $url);
        }

        $language = str_replace('_', '-', $locale);
        [$status, $data] = $this->googleFetch($property, self::INSPECTION_URL, [
            'inspectionUrl' => $url,
            'siteUrl' => $property,
            ...preg_match('/\A[a-z]{2,3}(?:-[a-zA-Z0-9]{2,8}){0,3}\z/D', $language) ? ['languageCode' => $language] : [],
        ]);
        if ($data === null) {
            return SearchConsoleResponse::inspection($status, $url);
        }
        $result = $data['inspectionResult']['indexStatusResult'] ?? null;

        return is_array($result) && $result !== [] ? SearchConsoleResponse::inspection('available', $url, $result)
            : SearchConsoleResponse::inspection('no_data', $url);
    }

    private function searchConsole(): array
    {
        $property = $this->property->configured();
        $site = $this->property->site();
        if ($site === null) {
            return $this->result('not_configured');
        }
        [$start, $end] = $this->googleDates();
        [$status, $data] = $this->googleFetch($property, self::GOOGLE_URL.rawurlencode($property ?? '').'/searchAnalytics/query', [
            ...$this->googleAnalyticsPayload($site, $start, $end), 'rowLimit' => 1,
        ]);
        if ($data === null) {
            return $this->result($status);
        }
        $rows = $data['rows'] ?? [];
        if ($rows === []) {
            return $this->result('no_data');
        }
        $row = $rows[0] ?? null;
        $clicks = SearchConsoleResponse::count($row['clicks'] ?? null);
        $impressions = SearchConsoleResponse::count($row['impressions'] ?? null);
        $position = SearchConsoleResponse::number($row['position'] ?? null);
        if ($clicks === null || $impressions === null || $position === null) {
            return $this->result('unavailable');
        }

        return $this->result('available', $this->metrics($start, $end, $clicks, $impressions, $position));
    }

    private function googleReport(SearchConsoleReport $report): array
    {
        $property = $this->property->configured();
        $site = $this->property->site();
        if ($site === null) {
            return SearchConsoleResponse::report('not_configured');
        }
        $base = self::GOOGLE_URL.rawurlencode($property ?? '');
        if ($report === SearchConsoleReport::Sitemaps) {
            [$status, $data] = $this->googleFetch($property, $base.'/sitemaps');
            $rows = $data === null ? null : $this->googleSitemapRows($data['sitemap'] ?? []);

            return $this->reportResult($status, $rows);
        }

        [$start, $end] = $this->googleDates();
        [$status, $data] = $this->googleFetch($property, $base.'/searchAnalytics/query', [
            ...$this->googleAnalyticsPayload($site, $start, $end),
            'dimensions' => [$report->value], 'rowLimit' => SearchConsoleResponse::ROW_LIMIT,
        ]);
        $rows = $data === null ? null : SearchConsoleResponse::analytics($data['rows'] ?? []);

        return $this->reportResult($status, $rows, $start, $end);
    }

    private function googleAnalyticsPayload(string $site, string $start, string $end): array
    {
        return [
            'startDate' => $start,
            'endDate' => $end,
            'type' => 'web',
            'dataState' => 'final',
            'dimensionFilterGroups' => [[
                'groupType' => 'and',
                'filters' => [[
                    'dimension' => 'page',
                    'operator' => 'includingRegex',
                    'expression' => '^'.preg_quote(rtrim($site, '/'), '~').'([/?]|$)',
                ]],
            ]],
        ];
    }

    private function googleSitemapRows(mixed $rows): ?array
    {
        if (! is_array($rows) || ! array_is_list($rows)) {
            return null;
        }

        return SearchConsoleResponse::sitemaps(array_values(array_filter($rows, fn (mixed $row): bool => is_array($row)
            && $this->property->containsSiteUrl($row['path'] ?? null))));
    }

    private function bing(): array
    {
        [$status, $rows] = $this->bingFetch(self::BING_URL);
        if ($rows === null) {
            return $this->result($status);
        }
        $end = CarbonImmutable::yesterday(self::PACIFIC)->toDateString();
        $start = CarbonImmutable::yesterday(self::PACIFIC)->subDays(27)->toDateString();
        $days = [];
        foreach ($rows as $row) {
            $day = SearchConsoleResponse::bingDate($row['Date'] ?? null)?->toDateString();
            $clicks = SearchConsoleResponse::count($row['Clicks'] ?? null);
            $impressions = SearchConsoleResponse::count($row['Impressions'] ?? null);
            if ($day === null || $clicks === null || $impressions === null) {
                return $this->result('unavailable');
            }
            if ($day >= $start && $day <= $end) {
                $days[$day] = [$clicks, $impressions];
            }
        }
        if ($days === []) {
            return $this->result('no_data');
        }
        ksort($days, SORT_STRING);

        return $this->result('available', $this->metrics(
            array_key_first($days), array_key_last($days), array_sum(array_column($days, 0)), array_sum(array_column($days, 1)),
        ));
    }

    private function bingReport(SearchConsoleReport $report): array
    {
        $method = match ($report) {
            SearchConsoleReport::Query => 'GetQueryStats',
            SearchConsoleReport::Page => 'GetPageStats',
            SearchConsoleReport::Sitemaps => 'GetFeeds',
            default => null,
        };
        if ($method === null) {
            return SearchConsoleResponse::report('unsupported');
        }

        [$status, $data] = $this->bingFetch(self::BING_BASE_URL.$method);
        $rows = $data === null ? null : ($report === SearchConsoleReport::Sitemaps
            ? SearchConsoleResponse::sitemaps($data, bing: true) : SearchConsoleResponse::analytics($data, bing: true));

        return $this->reportResult($status, $rows);
    }

    /** @return array{string, ?array} */
    private function googleFetch(?string $property, string $endpoint, ?array $payload = null): array
    {
        $path = config('seo-indexing.search_console_credentials_file');
        if ($property === null || ! $this->google->configured($path)) {
            return ['not_configured', null];
        }
        if (! $this->providerNetworkAllowed()) {
            return ['unavailable', null];
        }
        try {
            $token = $this->google->token(self::GOOGLE_SCOPE, $path);
            if ($token instanceof IndexingDelivery) {
                return ['unavailable', null];
            }
            $request = $this->request()->withToken($token);
            $response = $payload === null ? $request->get($endpoint) : $request->post($endpoint, $payload);

            return $this->providerData($response);
        } catch (ConnectionException) {
            return ['unavailable', null];
        }
    }

    /** @return array{string, ?array} */
    private function bingFetch(string $endpoint): array
    {
        $site = $this->bingSite();
        $key = $this->bingKey();
        if ($site === null || $key === null) {
            return ['not_configured', null];
        }
        if (! $this->providerNetworkAllowed()) {
            return ['unavailable', null];
        }
        try {
            [$status, $data] = $this->providerData($this->request()->get($endpoint, ['siteUrl' => $site, 'apikey' => $key]));
            $rows = $data['d'] ?? null;

            return $data !== null && is_array($rows) && array_is_list($rows) ? ['available', $rows] : ($data === null
                ? [$status, null] : ['unavailable', null]);
        } catch (ConnectionException) {
            return ['unavailable', null];
        }
    }

    /** @return array{string, ?array} */
    private function providerData(Response $response): array
    {
        if (! $response->ok() || strlen($response->body()) > 2 * 1024 * 1024) {
            return ['unavailable', null];
        }
        $data = $response->json();

        return is_array($data) && ($data === [] || ! array_is_list($data)) ? ['available', $data] : ['unavailable', null];
    }

    private function reportResult(string $status, ?array $rows, ?string $start = null, ?string $end = null): array
    {
        if ($rows === null) {
            return SearchConsoleResponse::report($status === 'available' ? 'unavailable' : $status);
        }

        return SearchConsoleResponse::report($rows === [] ? 'no_data' : 'available', $rows, $start, $end);
    }

    /** @return array{string, string} */
    private function googleDates(): array
    {
        $end = CarbonImmutable::today(self::PACIFIC)->subDays(3);

        return [$end->subDays(27)->toDateString(), $end->toDateString()];
    }

    private function bingSite(): ?string
    {
        return SearchConsoleProperty::httpsSite(config('seo-indexing.bing_site_url'));
    }

    private function bingKey(): ?string
    {
        $path = config('seo-indexing.bing_key_file');
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $key = trim((string) @file_get_contents($path, length: 1025));

        return preg_match('/\A[\x21-\x7e]{1,1024}\z/', $key) === 1 ? $key : null;
    }

    private function providerNetworkAllowed(): bool
    {
        return ! app()->environment('testing') || Http::preventingStrayRequests();
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)->withOptions(['verify' => true]);
    }

    private function result(string $status, ?array $metrics = null): array
    {
        return ['status' => $status, 'metrics' => $metrics];
    }

    private function metrics(string $start, string $end, int $clicks, int $impressions, ?float $position = null): array
    {
        return [
            'start_date' => $start, 'end_date' => $end, 'clicks' => $clicks, 'impressions' => $impressions,
            'ctr' => $impressions > 0 ? $clicks / $impressions : null, 'position' => $position,
        ];
    }
}
