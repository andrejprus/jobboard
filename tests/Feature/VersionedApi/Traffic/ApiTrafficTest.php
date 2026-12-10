<?php

namespace Tests\Feature\VersionedApi\Traffic;

use App\Enums\Identity\DeviceTokenAbility;
use App\Http\Middleware\Api\ConditionalPublicResponse;
use App\Http\Responses\ApiContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ApiTrafficTest extends TestCase
{
    use RefreshDatabase;

    private const LANGUAGES = '/api/v1/public/languages';

    private const NOTIFICATIONS = '/api/v1/candidate/notifications';

    public function test_request_id_is_available_in_the_log_context_and_on_api_errors(): void
    {
        Route::get('/api/v1/test-request-context', fn () => response()->json(['context_id' => Context::get('request_id')]));

        $this->getJson('/api/v1/test-request-context', ['X-Request-ID' => 'client.100_ok-1'])
            ->assertOk()
            ->assertHeader('X-Request-ID', 'client.100_ok-1')
            ->assertJsonPath('context_id', 'client.100_ok-1');
        $this->assertFalse(Context::has('request_id'));

        $this->getJson('/api/v1/public/nonexistent-route', ['X-Request-ID' => 'missing-route-1'])
            ->assertNotFound()
            ->assertHeader('X-Request-ID', 'missing-route-1');
        $this->postJson(self::LANGUAGES, [], ['X-Request-ID' => 'method-rejected-1'])
            ->assertMethodNotAllowed()
            ->assertHeader('X-Request-ID', 'method-rejected-1');
        $this->get('/up')->assertOk()->assertHeaderMissing('X-Request-ID');
    }

    public function test_invalid_and_omitted_identifiers_are_replaced_without_leaking_between_requests(): void
    {
        $previousId = null;
        foreach (['bad value', str_repeat('a', 65), 'multiple, ids', null] as $input) {
            $headers = $input === null ? [] : ['X-Request-ID' => $input];
            $response = $this->getJson(self::LANGUAGES, $headers)->assertOk();
            $id = $response->baseResponse->headers->get('X-Request-ID');

            $this->assertNotNull($id);
            $this->assertTrue(Str::isUuid($id));
            $this->assertNotSame($previousId, $id);
            $previousId = $id;
        }
    }

    public function test_get_and_head_share_a_locale_specific_conditional_validator(): void
    {
        $headers = ['Accept-Language' => 'en'];
        $initial = $this->getJson(self::LANGUAGES, $headers)->assertOk();
        $etag = $initial->baseResponse->getEtag();
        $this->assertNotNull($etag);
        $this->assertContains('Accept', $initial->baseResponse->getVary());
        $this->assertContains('Accept-Language', $initial->baseResponse->getVary());

        $this->json('HEAD', self::LANGUAGES, [], $headers)
            ->assertOk()
            ->assertContent('')
            ->assertHeader('ETag', $etag);

        $conditional = $headers + ['If-None-Match' => '"outdated", W/'.str_replace('W/', '', $etag)];
        $cached = $this->getJson(self::LANGUAGES, $conditional)
            ->assertNoContent(304)
            ->assertHeader('ETag', $etag)
            ->assertHeader('Cache-Control', $initial->baseResponse->headers->get('Cache-Control'));
        $this->assertSame($initial->baseResponse->getVary(), $cached->baseResponse->getVary());
        $this->json('HEAD', self::LANGUAGES, [], $conditional)->assertNoContent(304)->assertHeader('ETag', $etag);

        $differentLocale = $this->getJson(self::LANGUAGES, ['Accept-Language' => 'lt', 'If-None-Match' => $etag])
            ->assertOk()
            ->assertHeader('Content-Language', 'lt');
        $this->assertNotSame($etag, $differentLocale->baseResponse->getEtag());
    }

    public function test_negotiated_media_type_has_its_own_validator_for_get_and_head(): void
    {
        $legacy = $this->getJson(self::LANGUAGES)->assertOk()->baseResponse->getEtag();
        $this->assertNotNull($legacy);
        $headers = ['Accept' => ApiContract::MEDIA_TYPE, 'If-None-Match' => $legacy];
        $negotiated = $this->getJson(self::LANGUAGES, $headers)
            ->assertOk()->assertHeader('Content-Type', ApiContract::MEDIA_TYPE);
        $etag = $negotiated->baseResponse->getEtag();
        $this->assertNotNull($etag);
        $this->assertNotSame($legacy, $etag);

        $this->json('HEAD', self::LANGUAGES, [], $headers)
            ->assertOk()->assertContent('')->assertHeader('ETag', $etag);
        $this->json('HEAD', self::LANGUAGES, [], ['If-None-Match' => $etag] + $headers)
            ->assertNoContent(304)->assertHeader('ETag', $etag);
    }

    public function test_conditional_cache_skips_credentials_sessions_private_routes_and_errors(): void
    {
        $conditional = ['If-None-Match' => '*'];

        $this->getJson(self::LANGUAGES, $conditional + ['Authorization' => 'Bearer test-credential'])
            ->assertOk()->assertHeaderMissing('ETag');
        $this->getJson(self::LANGUAGES, $conditional + ['Cookie' => 'ui_preference=compact'])
            ->assertOk()->assertHeaderMissing('ETag');
        $this->getJson(self::LANGUAGES, $conditional + $this->spaHeaders())
            ->assertOk()->assertHeaderMissing('ETag');
        $this->getJson('/api/v1/public/jobs', $conditional)
            ->assertOk()->assertHeaderMissing('ETag');
        $this->getJson('/api/v1/public/translations/zz', $conditional)
            ->assertNotFound()->assertHeaderMissing('ETag');

        $this->actingAs($this->seeker())->getJson(self::NOTIFICATIONS, $conditional)
            ->assertOk()->assertHeaderMissing('ETag');
    }

    public function test_conditional_cache_keeps_existing_metadata_and_an_explicit_no_store_policy(): void
    {
        $middleware = new ConditionalPublicResponse;
        $request = Request::create(self::LANGUAGES);
        $request->setRouteResolver(fn () => Route::getRoutes()->getByName('audience.public.languages.index'));
        $modified = 'Mon, 08 Jun 2020 10:00:00 GMT';
        $headers = ['Vary' => 'Accept-Language, X-Client-Format', 'Last-Modified' => $modified];
        $response = fn () => new JsonResponse(['data' => []], 200, $headers);

        $request->headers->set('If-Modified-Since', $modified);
        $notModified = $middleware->handle($request, $response);
        $this->assertSame(304, $notModified->getStatusCode());
        $this->assertSame($modified, $notModified->headers->get('Last-Modified'));
        $this->assertSame(['Accept-Language', 'X-Client-Format', 'Accept'], $notModified->getVary());

        $request->headers->set('If-None-Match', '"previous-version"');
        $this->assertSame(200, $middleware->handle($request, $response)->getStatusCode());

        $request->headers->set('If-None-Match', '*');
        $noStore = $middleware->handle(
            $request,
            fn () => new JsonResponse(['data' => []], 200, $headers + ['Cache-Control' => 'private, no-store']),
        );
        $this->assertSame(200, $noStore->getStatusCode());
        $this->assertNull($noStore->getEtag());
        $this->assertTrue($noStore->headers->hasCacheControlDirective('no-store'));
    }

    public function test_rate_limits_share_a_guest_quota_and_isolate_authenticated_accounts(): void
    {
        config([
            'api.rate_limits.anonymous_per_minute' => 1,
            'api.rate_limits.authenticated_per_minute' => 2,
        ]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
        $this->getJson(self::LANGUAGES)->assertOk()->assertHeader('X-RateLimit-Limit', '1');
        $limited = $this->getJson('/api/v1/public/categories', [
            'Accept' => ApiContract::MEDIA_TYPE,
            'X-Request-ID' => 'guest-limit',
        ])->assertTooManyRequests()
            ->assertHeader('X-Request-ID', 'guest-limit')
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'rate_limited');
        $this->assertGreaterThan(0, (int) $limited->baseResponse->headers->get('Retry-After'));

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        $this->getJson(self::LANGUAGES)->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
        $firstPerson = $this->seeker();
        $secondPerson = $this->seeker();
        $firstToken = $firstPerson->createToken('traffic', [DeviceTokenAbility::CandidateRead->value])->plainTextToken;
        $otherDevice = $firstPerson->createToken('traffic-2', [DeviceTokenAbility::CandidateRead->value])->plainTextToken;
        $secondToken = $secondPerson->createToken('traffic', [DeviceTokenAbility::CandidateRead->value])->plainTextToken;
        $authenticated = function (string $token) {
            $this->forgetAuthentication();

            return $this->getJson(self::NOTIFICATIONS, ['Authorization' => 'Bearer '.$token]);
        };

        $authenticated($firstToken)->assertOk()->assertHeader('X-RateLimit-Limit', '2');
        $authenticated($firstToken)->assertOk();
        $authenticated($otherDevice)->assertTooManyRequests();
        $authenticated($secondToken)->assertOk();
        $this->travel(61)->seconds();
        $authenticated($firstToken)->assertOk()->assertHeader('X-RateLimit-Remaining', '1');
    }
}
