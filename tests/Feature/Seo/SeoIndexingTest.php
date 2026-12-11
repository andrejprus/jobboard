<?php

namespace Tests\Feature\Seo;

use App\Enums\Jobs\JobStatus;
use App\Models\Jobs\JobListing;
use App\Models\Seo\IndexingRequest;
use App\Models\Seo\SeoMetadata;
use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\Indexing\GoogleIndexingClient;
use App\Services\Seo\Indexing\IndexingOutbox;
use App\Services\Seo\Indexing\SearchProviderDiagnostics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class SeoIndexingTest extends TestCase
{
    use RefreshDatabase;

    private ?string $credentialsPath = null;

    private ?string $bingKeyPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seo-indexing.site_url' => 'https://jobs.example.test', 'seo-indexing.capture' => true, 'seo-indexing.enabled' => false]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if ($this->credentialsPath !== null) {
            unlink($this->credentialsPath);
        }
        if ($this->bingKeyPath !== null) {
            unlink($this->bingKeyPath);
        }
        parent::tearDown();
    }

    public function test_job_events_record_only_the_committed_public_state_and_never_deliver_inline(): void
    {
        try {
            DB::transaction(function (): void {
                $this->publishedJob();
                throw new RuntimeException('rollback fixture');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback fixture', $exception->getMessage());
        }
        $this->assertDatabaseEmpty(IndexingRequest::class);

        $job = DB::transaction(fn () => $this->publishedJob());
        $url = 'https://jobs.example.test/jobs/'.$job->slug;
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'url' => $url, 'type' => 'URL_UPDATED', 'status' => 'pending']);
        $this->assertDatabaseCount(IndexingRequest::class, 1);
        $job->touch();
        $this->assertDatabaseCount(IndexingRequest::class, 1);

        $job->update(['title' => 'Updated engineer role']);
        $this->assertDatabaseCount(IndexingRequest::class, 2);
        $job->update(['status' => JobStatus::Closed]);
        $this->assertSame('URL_DELETED', IndexingRequest::query()->latest('id')->value('type')->value);
        Http::assertNothingSent();
    }

    public function test_worker_signs_google_oauth_and_limits_delivery_by_pacific_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 23:59:30', 'America/Los_Angeles'));
        $publicKey = $this->enableGoogle();
        config(['seo-indexing.daily_limit' => 1]);
        $first = $this->publishedJob();
        $second = $this->publishedJob();
        Http::fake([
            GoogleIndexingClient::TOKEN_URL => Http::response(['access_token' => 'fake-bearer', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            GoogleIndexingClient::PUBLISH_URL => Http::response(['urlNotificationMetadata' => []]),
        ]);

        $outbox = app(IndexingOutbox::class);
        $result = $outbox->process(10);
        $this->assertSame(1, $result['sent']);
        $this->assertSame('daily_quota', $result['reason']);
        $this->assertSame(1, $outbox->status()['daily_used']);
        Http::assertSent(function (Request $request) use ($publicKey): bool {
            if ($request->url() !== GoogleIndexingClient::TOKEN_URL) {
                return false;
            }
            [$header, $claims, $signature] = explode('.', $request['assertion']);
            $payload = json_decode(base64_decode(strtr($claims, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $request['grant_type']);
            $this->assertSame('https://www.googleapis.com/auth/indexing', $payload['scope']);
            $this->assertSame(GoogleIndexingClient::TOKEN_URL, $payload['aud']);
            $this->assertSame(1, openssl_verify($header.'.'.$claims, base64_decode(strtr($signature, '-_', '+/')), $publicKey, OPENSSL_ALGO_SHA256));

            return true;
        });
        Http::assertSent(fn (Request $request): bool => $request->url() === GoogleIndexingClient::PUBLISH_URL
            && $request->hasHeader('Authorization', 'Bearer fake-bearer') && $request['type'] === 'URL_UPDATED'
            && $request['url'] === 'https://jobs.example.test/jobs/'.$first->slug);

        $this->travel(45)->seconds();
        $this->assertSame(0, $outbox->status()['daily_used']);
        $this->assertSame(1, $outbox->process()['sent']);
        Http::assertSent(fn (Request $request): bool => $request->url() === GoogleIndexingClient::PUBLISH_URL
            && $request['url'] === 'https://jobs.example.test/jobs/'.$second->slug);
        Http::assertSentCount(3);
    }

    public function test_retry_after_throttles_other_urls_and_failed_ones_can_be_requeued(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:00:00', 'UTC'));
        $this->enableGoogle();
        $job = $this->publishedJob();
        Http::fake([
            GoogleIndexingClient::TOKEN_URL => Http::response(['access_token' => 'fake-bearer', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            GoogleIndexingClient::PUBLISH_URL => Http::sequence()->push([], 429, ['Retry-After' => '120'])->push([], 403)->push([]),
        ]);
        $outbox = app(IndexingOutbox::class);
        $this->assertSame(1, $outbox->process()['scheduled']);
        $request = IndexingRequest::query()->sole();
        $this->assertSame('google_rate_limited', $request->error_code);
        $this->assertSame(120, (int) now()->diffInSeconds($request->available_at));
        $this->publishedJob();
        $this->assertSame('provider_quota', $outbox->process()['reason']);
        Http::assertSentCount(2);

        $this->travel(121)->seconds();
        $this->assertSame(1, $outbox->process(1)['failed']);
        $failed = IndexingRequest::query()->where('status', 'failed')->sole();
        $this->artisan('seo:indexing:retry', ['id' => $failed->id])->expectsOutput('{"retried":1}')->assertSuccessful();
        $this->assertSame(1, $outbox->process(1)['sent']);
        $this->assertDatabaseHas(IndexingRequest::class, ['id' => $failed->id, 'status' => 'pending']);
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'status' => 'sent']);
    }

    public function test_schema_loss_is_not_deletion_but_expiration_is_processed_without_a_scheduler(): void
    {
        $job = $this->publishedJob();
        $job->update(['description' => '']);
        $this->assertDatabaseMissing(IndexingRequest::class, ['type' => 'URL_DELETED']);
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'status' => 'superseded']);

        $job->update(['description' => 'Public description for a time-limited posting.', 'expires_at' => now()->addMinute()]);
        $this->enableGoogle();
        Http::fake([
            GoogleIndexingClient::TOKEN_URL => Http::response(['access_token' => 'fake-bearer', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            GoogleIndexingClient::PUBLISH_URL => Http::response([]),
        ]);
        $outbox = app(IndexingOutbox::class);
        $this->assertSame(1, $outbox->process()['sent']);
        $this->travel(61)->seconds();
        $this->assertSame(1, $outbox->process()['sent']);
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'type' => 'URL_DELETED', 'status' => 'sent']);
        Http::assertSent(fn (Request $request): bool => $request->url() === GoogleIndexingClient::PUBLISH_URL && $request['type'] === 'URL_DELETED');
    }

    public function test_a_verified_noindex_override_preempts_a_pending_update(): void
    {
        $this->withoutVite();
        $job = $this->publishedJob();
        $locale = app(ManagedLanguage::class)->activeLanguages()->first()->code;
        SeoMetadata::query()->create(['locale' => $locale, 'path' => '/jobs/'.$job->slug, 'data' => ['robots' => 'noindex,follow']]);
        $this->get('/jobs/'.$job->slug, ['Accept-Language' => $locale])->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
        $this->enableGoogle();
        Http::fake([
            GoogleIndexingClient::TOKEN_URL => Http::response(['access_token' => 'fake-bearer', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            GoogleIndexingClient::PUBLISH_URL => Http::response([]),
        ]);

        $result = app(IndexingOutbox::class)->process();
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, $result['sent']);
        Http::assertNotSent(fn (Request $request): bool => $request->url() === GoogleIndexingClient::PUBLISH_URL && $request['type'] === 'URL_UPDATED');
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'type' => 'URL_DELETED', 'status' => 'sent']);
    }

    public function test_hard_delete_keeps_the_public_url_for_the_removal_notification(): void
    {
        $job = $this->publishedJob();
        DB::transaction(fn () => $job->delete());

        $this->assertModelMissing($job);
        $this->assertDatabaseHas(IndexingRequest::class, [
            'job_id' => $job->id, 'url' => 'https://jobs.example.test/jobs/'.$job->slug, 'type' => 'URL_DELETED', 'status' => 'pending',
        ]);
        Http::assertNothingSent();
    }

    public function test_without_credentials_the_local_outbox_is_readable_and_does_not_send(): void
    {
        $job = $this->publishedJob();
        config(['seo-indexing.enabled' => true]);
        $outbox = app(IndexingOutbox::class);
        $this->assertSame('not_configured', $outbox->process()['reason']);
        $this->assertFalse($outbox->status()['configured']);
        $this->assertSame($job->id, $outbox->paginate(1, 1)->items()[0]->job_id);
        $this->artisan('seo:indexing:status')->assertSuccessful();
        $this->artisan('seo:indexing:process', ['--limit' => 0])->assertExitCode(2);
        Http::assertNothingSent();
    }

    public function test_a_second_worker_does_not_send_a_newer_revision_while_the_same_url_has_a_live_claim(): void
    {
        $this->enableGoogle();
        $job = $this->publishedJob();
        $first = true;
        Http::fake([
            GoogleIndexingClient::TOKEN_URL => Http::response(['access_token' => 'fake-bearer', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            GoogleIndexingClient::PUBLISH_URL => function () use (&$first, $job) {
                if ($first) {
                    $first = false;
                    $job->update(['title' => 'Latest job revision']);
                    $this->assertSame(0, app(IndexingOutbox::class)->process()['claimed']);
                }

                return Http::response([]);
            },
        ]);
        $outbox = app(IndexingOutbox::class);
        $this->assertSame(1, $outbox->process(1)['sent']);
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'status' => 'sent']);
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $job->id, 'status' => 'pending']);
        $this->assertSame(1, $outbox->process(1)['sent']);
        Http::assertSentCount(3);
    }

    public function test_explicit_backfill_walks_a_bounded_cursor_and_recovers_missing_observations_without_sending(): void
    {
        config(['seo-indexing.capture' => false]);
        $first = $this->publishedJob();
        $second = $this->publishedJob();
        $this->assertDatabaseEmpty(IndexingRequest::class);
        config(['seo-indexing.capture' => true, 'seo-indexing.enabled' => true]);

        $this->artisan('seo:indexing:reconcile', ['--limit' => 1])
            ->expectsOutput('{"scanned":1,"next_after_id":'.$first->id.',"complete":false,"reason":null}')->assertSuccessful();
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $first->id, 'status' => 'pending']);
        $this->assertDatabaseMissing(IndexingRequest::class, ['job_id' => $second->id]);
        $this->artisan('seo:indexing:reconcile', ['--after-id' => $first->id, '--limit' => 1])
            ->expectsOutput('{"scanned":1,"next_after_id":'.$second->id.',"complete":true,"reason":null}')->assertSuccessful();
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $second->id, 'status' => 'pending']);

        $first->updateQuietly(['title' => 'Change recovered from the current source']);
        $this->artisan('seo:indexing:reconcile')->assertSuccessful();
        $this->assertDatabaseCount(IndexingRequest::class, 3);
        $this->assertDatabaseHas(IndexingRequest::class, ['job_id' => $first->id, 'status' => 'superseded']);
        Http::assertNothingSent();
    }

    public function test_diagnostics_fetches_only_configured_properties_and_keeps_metrics_nullable_without_data(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:00:00', 'UTC'));
        $diagnostics = app(SearchProviderDiagnostics::class);
        $this->assertSame(['status' => 'not_configured', 'metrics' => null], $diagnostics->fetch()['google_search_console']);
        Http::assertNothingSent();

        $this->enableGoogle();
        $this->bingKeyPath = tempnam(sys_get_temp_dir(), 'seo-bing-fixture-');
        file_put_contents($this->bingKeyPath, 'bing-fixture-key');
        config([
            'seo-indexing.search_console_property' => 'sc-domain:example.test',
            'seo-indexing.search_console_credentials_file' => $this->credentialsPath,
            'seo-indexing.bing_site_url' => 'https://jobs.example.test/', 'seo-indexing.bing_key_file' => $this->bingKeyPath,
        ]);
        $this->assertSame(['status' => 'configured', 'metrics' => null], $diagnostics->status()['bing_webmaster']);
        Http::assertNothingSent();

        $google = SearchProviderDiagnostics::GOOGLE_URL.'sc-domain%3Aexample.test/searchAnalytics/query';
        $bing = SearchProviderDiagnostics::BING_URL;
        $day = CarbonImmutable::parse('2026-12-08 00:00:00', 'America/Los_Angeles')->getTimestampMs();
        Http::fake([
            GoogleIndexingClient::TOKEN_URL => Http::response(['access_token' => 'fake-bearer', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            $google => Http::response(['rows' => [['clicks' => 8, 'impressions' => 100, 'position' => 3.2]]]),
            $bing.'?*' => Http::response(['d' => [['Date' => '/Date('.$day.'-0800)/', 'Clicks' => 12, 'Impressions' => 240]]]),
        ]);
        $summary = $diagnostics->fetch();
        $this->assertSame(['start_date' => '2026-11-10', 'end_date' => '2026-12-07', 'clicks' => 8, 'impressions' => 100, 'ctr' => 0.08, 'position' => 3.2],
            $summary['google_search_console']['metrics']);
        $this->assertSame(['start_date' => '2026-12-08', 'end_date' => '2026-12-08', 'clicks' => 12, 'impressions' => 240, 'ctr' => 0.05, 'position' => null],
            $summary['bing_webmaster']['metrics']);
        Http::assertSent(fn (Request $request): bool => $request->url() === $google && $request->hasHeader('Authorization', 'Bearer fake-bearer')
            && $request['type'] === 'web' && $request['dataState'] === 'final');
        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== GoogleIndexingClient::TOKEN_URL) {
                return false;
            }
            $claims = explode('.', $request['assertion'])[1];

            return json_decode(base64_decode(strtr($claims, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR)['scope'] === 'https://www.googleapis.com/auth/webmasters.readonly';
        });
    }

    private function enableGoogle(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        $this->credentialsPath = tempnam(sys_get_temp_dir(), 'seo-indexing-fixture-');
        file_put_contents($this->credentialsPath, json_encode([
            'type' => 'service_account', 'client_email' => 'fixture@example.test', 'private_key' => $private,
        ], JSON_THROW_ON_ERROR));
        config(['seo-indexing.enabled' => true, 'seo-indexing.credentials_file' => $this->credentialsPath]);

        return openssl_pkey_get_details($key)['key'];
    }

    private function publishedJob(): JobListing
    {
        $job = JobListing::factory()->published()->create([
            'title' => 'Software engineer', 'description' => 'Build reliable tools and maintain our public web application.',
            'country' => 'Lithuania', 'city' => 'Vilnius', 'published_at' => now()->subHour(), 'expires_at' => now()->addWeek(),
        ]);
        $job->jobFormDetails()->create(['data' => [
            'location' => ['country' => 'LT', 'city_name' => 'Vilnius'],
            'conditions' => ['application_deadline' => now()->addDays(6)->toDateString()],
            'application' => ['method' => 'internal'],
        ]]);

        return $job;
    }
}
