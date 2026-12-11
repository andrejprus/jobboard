<?php

namespace Tests\Feature\Seo;

use App\Enums\Identity\AdminLevel;
use App\Enums\Seo\IndexingStatus;
use App\Enums\Seo\IndexingType;
use App\Models\Seo\IndexingRequest;
use App\Models\Users\User;
use App\Services\Seo\Indexing\GoogleServiceAccount;
use App\Services\Seo\Indexing\SearchProviderDiagnostics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class SeoSearchProviderReportsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/seo/indexing/providers';

    private const SITE = 'https://jobs.example.test/';

    private const PROPERTY = 'sc-domain:example.test';

    private ?string $credentialsPath = null;

    private ?string $bingKeyPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'seo-indexing.site_url' => self::SITE,
            'seo-indexing.search_console_property' => null,
            'seo-indexing.search_console_credentials_file' => null,
            'seo-indexing.bing_site_url' => null,
            'seo-indexing.bing_key_file' => null,
        ]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach (array_filter([$this->credentialsPath, $this->bingKeyPath]) as $path) {
            unlink($path);
        }
        parent::tearDown();
    }

    public function test_permissions_and_invalid_input_are_enforced_before_provider_access(): void
    {
        $path = self::API.'/report';
        $this->postJson($path, ['report' => 'query'])->assertUnauthorized();
        $this->actingAs(User::factory()->admin(AdminLevel::Moderator)->create())
            ->postJson($path, ['report' => 'query'])->assertForbidden();
        $this->postJson(self::API.'/inspect', ['url' => self::SITE.'jobs'])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())
            ->postJson($path, ['report' => 'all'])->assertUnprocessable()->assertJsonValidationErrors('report');
        Http::assertNothingSent();
    }

    public static function dimensions(): array
    {
        return [
            'query' => ['query', 'Laravel jobs', 'GetQueryStats'],
            'page' => ['page', self::SITE.'jobs/laravel-developer', 'GetPageStats'],
            'country' => ['country', 'ltu', null],
            'device' => ['device', 'MOBILE', null],
        ];
    }

    #[DataProvider('dimensions')]
    public function test_explicit_report_loads_a_bounded_dimension_with_measured_metrics(string $dimension, string $key, ?string $bingMethod): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:00:00', 'UTC'));
        $this->configureGoogle();
        $this->configureBing();
        $endpoint = SearchProviderDiagnostics::GOOGLE_URL.rawurlencode(self::PROPERTY).'/searchAnalytics/query';
        $bing = $bingMethod === null ? [] : [
            SearchProviderDiagnostics::BING_BASE_URL.$bingMethod.'?*' => Http::response([
                'd' => [['Query' => $key, 'Clicks' => 1, 'Impressions' => 2, 'AvgImpressionPosition' => 4]],
            ]),
        ];
        Http::fake([
            GoogleServiceAccount::TOKEN_URL => self::token(),
            $endpoint => Http::response(['rows' => array_fill(0, 101, [
                'keys' => [$key], 'clicks' => 0, 'impressions' => 20, 'ctr' => 0, 'position' => 2.5,
            ])]),
            ...$bing,
        ]);
        $this->actingAs(User::factory()->admin()->create());
        Http::assertNothingSent();

        $response = $this->postJson(self::API.'/report', ['report' => $dimension])->assertOk()
            ->assertJsonPath('data.report', $dimension)
            ->assertJsonPath('data.providers.google_search_console.start_date', '2026-11-10')
            ->assertJsonPath('data.providers.google_search_console.end_date', '2026-12-07')
            ->assertJsonCount(100, 'data.providers.google_search_console.rows')
            ->assertJsonPath('data.providers.google_search_console.rows.0', [
                'value' => $key, 'clicks' => 0, 'impressions' => 20, 'ctr' => 0, 'position' => 2.5,
            ])
            ->assertDontSee('provider-token')->assertDontSee('private_key')->assertDontSee('bing-fixture-key');

        if ($bingMethod !== null) {
            $response->assertJsonPath('data.providers.bing_webmaster.status', 'available')
                ->assertJsonPath('data.providers.bing_webmaster.rows.0.ctr', 0.5);
            Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), SearchProviderDiagnostics::BING_BASE_URL.$bingMethod.'?'));
        } else {
            $response->assertJsonPath('data.providers.bing_webmaster.status', 'unsupported');
            Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), SearchProviderDiagnostics::BING_BASE_URL));
        }
        Http::assertSent(fn (Request $request): bool => $request->url() === $endpoint
            && $request->hasHeader('Authorization', 'Bearer provider-token')
            && $request['rowLimit'] === 100 && $request['dimensions'] === [$dimension] && $request['dataState'] === 'final');
        Http::assertSent(function (Request $request) use ($endpoint): bool {
            if ($request->url() !== $endpoint) {
                return false;
            }
            $filter = $request['dimensionFilterGroups'][0]['filters'][0];
            $pattern = '~'.$filter['expression'].'~D';

            return $filter['dimension'] === 'page' && $filter['operator'] === 'includingRegex'
                && preg_match($pattern, self::SITE.'jobs') === 1
                && preg_match($pattern, 'https://other.example.test/jobs') === 0
                && preg_match($pattern, 'https://jobs.example.test.other.test/jobs') === 0;
        });
    }

    public function test_sitemap_reports_preserve_provider_status_and_unknown_counts(): void
    {
        $this->configureGoogle();
        $this->configureBing();
        $sitemap = self::SITE.'sitemap.xml';
        $endpoint = SearchProviderDiagnostics::GOOGLE_URL.rawurlencode(self::PROPERTY).'/sitemaps';
        Http::fake([
            GoogleServiceAccount::TOKEN_URL => self::token(),
            $endpoint => Http::response(['sitemap' => [
                ['path' => 'https://other.example.test/sitemap.xml', 'warnings' => '0'],
                ['path' => $sitemap, 'lastSubmitted' => '2026-12-10T09:30:00Z', 'isPending' => false,
                    'warnings' => '0', 'errors' => '1', 'secret_unlisted_value' => 'never-forward-this'],
            ]]),
            SearchProviderDiagnostics::BING_BASE_URL.'GetFeeds?*' => Http::response(['d' => [[
                'Url' => $sitemap, 'Status' => 'Success', 'LastCrawled' => '/Date(1796895000000+0000)/',
            ]]]),
        ]);
        $this->actingAs(User::factory()->admin()->create())->postJson(self::API.'/report', ['report' => 'sitemaps'])
            ->assertJsonCount(1, 'data.providers.google_search_console.rows')
            ->assertOk()->assertJsonPath('data.providers.google_search_console.rows.0', [
                'path' => $sitemap, 'last_submitted' => '2026-12-10T09:30:00Z', 'last_downloaded' => null,
                'pending' => false, 'provider_state' => null, 'errors' => 1, 'warnings' => 0,
            ])->assertJsonPath('data.providers.bing_webmaster.rows.0.provider_state', 'Success')
            ->assertJsonPath('data.providers.bing_webmaster.rows.0.errors', null)
            ->assertDontSee('never-forward-this');
        Http::assertSent(fn (Request $request): bool => $request->url() === $endpoint && $request->method() === 'GET');
    }

    public function test_inspection_is_scoped_to_the_public_site_and_google_url_prefix(): void
    {
        $property = self::SITE.'jobs/';
        $this->configureGoogle($property);
        $url = self::SITE.'jobs/engineering-role?lang=en';
        Http::fake([
            GoogleServiceAccount::TOKEN_URL => self::token(),
            SearchProviderDiagnostics::INSPECTION_URL => Http::response(['inspectionResult' => [
                'inspectionResultLink' => 'never-forward-this',
                'indexStatusResult' => [
                    'verdict' => 'PASS', 'coverageState' => 'Submitted and indexed', 'indexingState' => 'INDEXING_ALLOWED',
                    'robotsTxtState' => 'ALLOWED', 'pageFetchState' => 'SUCCESSFUL', 'googleCanonical' => $url,
                ],
            ]]),
        ]);
        $this->actingAs(User::factory()->admin()->create());
        foreach (['https://jobs.example.test.bad.test/jobs/engineering-role', self::SITE.'companies/engineering',
            self::SITE.'jobs/../admin', self::SITE.'jobs/engineering-role?token=private', self::SITE.'jobs/create'] as $invalid) {
            $this->postJson(self::API.'/inspect', ['url' => $invalid])->assertUnprocessable()->assertJsonValidationErrors('url');
        }
        Http::assertNothingSent();

        $this->postJson(self::API.'/inspect', ['url' => $url])->assertOk()
            ->assertJsonPath('data.verdict', 'PASS')->assertJsonPath('data.url', $url)
            ->assertJsonPath('data.last_crawl', null)->assertJsonPath('data.google_canonical', $url)
            ->assertDontSee('never-forward-this');
        Http::assertSent(fn (Request $request): bool => $request->url() === SearchProviderDiagnostics::INSPECTION_URL
            && $request['siteUrl'] === $property && $request['inspectionUrl'] === $url
            && $request->hasHeader('Authorization', 'Bearer provider-token'));
    }

    public function test_unconfigured_empty_and_unavailable_reports_have_no_invented_metrics(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $path = self::API.'/report';
        $this->postJson($path, ['report' => 'page'])->assertOk()
            ->assertJsonPath('data.providers.google_search_console.status', 'not_configured')
            ->assertJsonPath('data.providers.google_search_console.rows', []);
        Http::assertNothingSent();
        $this->configureGoogle();
        $endpoint = SearchProviderDiagnostics::GOOGLE_URL.rawurlencode(self::PROPERTY).'/searchAnalytics/query';
        Http::fake([
            GoogleServiceAccount::TOKEN_URL => self::token(),
            $endpoint => Http::sequence()->push([])->push(['error' => 'never-forward-this'], 429),
        ]);
        $this->postJson($path, ['report' => 'page'])->assertOk()
            ->assertJsonPath('data.providers.google_search_console.status', 'no_data')
            ->assertJsonPath('data.providers.google_search_console.rows', []);
        $this->postJson($path, ['report' => 'page'])->assertOk()
            ->assertJsonPath('data.providers.google_search_console.status', 'unavailable')
            ->assertJsonPath('data.providers.google_search_console.rows', [])
            ->assertDontSee('never-forward-this');
    }

    public function test_queue_status_filters_rows_without_filtering_dashboard_totals(): void
    {
        foreach ([IndexingStatus::Pending, IndexingStatus::Failed] as $index => $status) {
            $slug = 'report-fixture-'.$index;
            IndexingRequest::query()->create([
                'job_id' => $index + 1, 'slug' => $slug, 'url' => self::SITE.'jobs/'.$slug,
                'type' => IndexingType::Updated, 'status' => $status, 'available_at' => now(),
            ]);
        }
        $path = '/api/v1/admin/seo/indexing';
        $this->actingAs(User::factory()->admin()->create())
            ->getJson($path.'?status=failed')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('summary.counts.failed', 1)->assertJsonPath('summary.counts.pending', 1);
        $this->getJson($path.'?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'pending');
        $this->getJson($path)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($path.'?status=all')->assertUnprocessable()->assertJsonValidationErrors('status');
        Http::assertNothingSent();
    }

    private function configureGoogle(string $property = self::PROPERTY): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'seo-search-fixture-');
        file_put_contents($this->credentialsPath, json_encode([
            'type' => 'service_account', 'client_email' => 'seo@example.test', 'private_key' => $private,
        ], JSON_THROW_ON_ERROR));
        config([
            'seo-indexing.search_console_property' => $property,
            'seo-indexing.search_console_credentials_file' => $this->credentialsPath,
        ]);
    }

    private function configureBing(): void
    {
        $this->bingKeyPath = tempnam(sys_get_temp_dir(), 'seo-search-bing-fixture-');
        file_put_contents($this->bingKeyPath, 'bing-fixture-key');
        config(['seo-indexing.bing_site_url' => self::SITE, 'seo-indexing.bing_key_file' => $this->bingKeyPath]);
    }

    private static function token(): mixed
    {
        return Http::response(['token_type' => 'Bearer', 'access_token' => 'provider-token', 'expires_in' => 3600]);
    }
}
