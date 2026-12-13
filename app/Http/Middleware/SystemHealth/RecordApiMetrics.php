<?php

namespace App\Http\Middleware\SystemHealth;

use App\Models\SystemHealth\ApiRequestMetric;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class RecordApiMetrics
{
    private const ATTRIBUTE = 'cabinet_api_metrics';

    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $request->attributes->set(self::ATTRIBUTE, ['sql_ms' => 0, 'slow_queries' => 0]);
        $status = 500;

        try {
            $response = $next($request);
            $status = $response->getStatusCode();

            return $response;
        } catch (HttpExceptionInterface $error) {
            $status = $error->getStatusCode();
            throw $error;
        } catch (ValidationException $error) {
            $status = $error->status;
            throw $error;
        } catch (AuthenticationException $error) {
            $status = 401;
            throw $error;
        } catch (AuthorizationException $error) {
            $status = $error->status() ?? 403;
            throw $error;
        } catch (ModelNotFoundException $error) {
            $status = 404;
            throw $error;
        } finally {
            $stats = $request->attributes->get(self::ATTRIBUTE);
            $request->attributes->remove(self::ATTRIBUTE);

            $route = $request->route()?->uri() ?? 'unmatched API route';
            $duration = (int) ((hrtime(true) - $started) / 1_000_000);

            try {
                $bucket = ['hour' => now()->startOfHour(), 'route' => $request->method().' '.$route, 'status' => $status];
                $increments = ['requests' => 1, 'duration_ms' => $duration, ...$stats];
                DB::transaction(static function () use ($bucket, $increments): void {
                    // A concurrent request can win the first insert on a row-locking database.
                    if (ApiRequestMetric::query()->where($bucket)->incrementEach($increments) === 0) {
                        $metric = ApiRequestMetric::query()->createOrFirst($bucket, $increments);
                        if (! $metric->wasRecentlyCreated) {
                            ApiRequestMetric::query()->whereKey($metric->getKey())->incrementEach($increments);
                        }
                    }
                }, 3);
            } catch (Throwable $error) {
                // Storage failures must not change the result of the application request.
                // Keep bindings, route parameters and exception text out of diagnostics.
                logger()->warning('API metrics could not be recorded.', ['type' => $error::class]);
            }
        }
    }

    public static function recordQuery(QueryExecuted $query): void
    {
        if (! app()->bound('request')) {
            return;
        }

        $attributes = app('request')->attributes;
        $stats = $attributes->get(self::ATTRIBUTE);
        if ($stats === null) {
            return;
        }

        $stats['sql_ms'] += (int) round($query->time);
        $stats['slow_queries'] += (int) ($query->time >= 100);
        $attributes->set(self::ATTRIBUTE, $stats);
    }
}
