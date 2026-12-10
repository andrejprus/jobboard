<?php

namespace Tests\Feature\VersionedApi;

use App\Http\Middleware\Api\ConditionalPublicResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class OpenApiContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_published_document_matches_the_registered_versioned_routes(): void
    {
        $response = $this->get('/api/v1/public/openapi.json')
            ->assertOk()->assertHeader('Content-Type', 'application/vnd.oai.openapi+json');
        $spec = json_decode(file_get_contents($response->baseResponse->getFile()->getPathname()), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('3.1.1', $spec['openapi']);

        $actual = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD' && ! in_array($route->getName(), ConditionalPublicResponse::ROUTES, true)) {
                    continue;
                }

                $path = '/'.$route->uri();
                $key = strtolower($method);
                $operation = $spec['paths'][$path][$key];
                $this->assertSame($route->getAction('business_module'), $operation['x-jobboard-module'], $path);
                $this->assertArrayHasKey(429, $operation['responses'], $path);
                $actual[] = "{$key} {$path}";
            }
        }

        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = "{$method} {$path}";
            }
        }
        $this->assertEqualsCanonicalizing($actual, $documented);
        $this->assertCount(count(array_unique($actual)), $actual);
        $this->assertContains('candidate:read', $spec['components']['schemas']['ScopedTokenRequest']['properties']['abilities']['items']['enum']);
        $this->assertArrayHasKey(304, $spec['paths']['/api/v1/public/categories']['head']['responses']);
        $this->assertSame([['BrowserSession' => []]], $spec['paths']['/api/v1/auth/tokens']['get']['security']);
        $this->assertSame([['DeviceToken' => []]], $spec['paths']['/api/v1/auth/tokens/current']['delete']['security']);
    }
}
