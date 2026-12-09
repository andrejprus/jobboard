<?php

namespace Tests\Feature;

use App\Http\Middleware\Identity\EnsureUserHasRole;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApplicationBootTest extends TestCase
{
    public function test_app_service_provider_is_registered_and_booted(): void
    {
        $this->assertArrayHasKey(AppServiceProvider::class, $this->app->getLoadedProviders());
        $this->assertInstanceOf(AppServiceProvider::class, $this->app->getProvider(AppServiceProvider::class));
        $this->assertTrue($this->app->isBooted());
    }

    public function test_role_middleware_alias_is_registered(): void
    {
        $this->assertSame(EnsureUserHasRole::class, Route::getMiddleware()['role'] ?? null);
        $this->assertContains('role:employer', Route::getRoutes()->match(request()->create('/api/candidates'))->gatherMiddleware());
    }

    public function test_inspire_command_prints_a_quote(): void
    {
        $this->artisan('inspire')->assertSuccessful();
        $this->artisan('list')->expectsOutputToContain('Display an inspiring quote')->assertSuccessful();
    }
}
