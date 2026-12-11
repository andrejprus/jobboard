<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ApiTrafficServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('api-v1', function (Request $request): Limit {
            $user = $request->user();
            if ($user !== null) {
                return Limit::perMinute(max(1, (int) config('api.rate_limits.authenticated_per_minute')))
                    ->by('user:'.$user->getAuthIdentifier());
            }

            return Limit::perMinute(max(1, (int) config('api.rate_limits.anonymous_per_minute')))
                ->by('ip:'.$request->ip());
        });

        RateLimiter::for('public-media', fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('api.rate_limits.public_media_per_minute')),
        )->by((string) $request->ip()));
    }
}
