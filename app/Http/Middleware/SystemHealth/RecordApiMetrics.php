<?php

namespace App\Http\Middleware\SystemHealth;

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
                DB::statement(
                    'INSERT INTO api_request_metrics (hour, route, status, requests, duration_ms, sql_ms, slow_queries)
                    VALUES (?, ?, ?, 1, ?, ?, ?)
                    ON CONFLICT(hour, route, status) DO UPDATE SET requests = requests + 1,
                    duration_ms = duration_ms + excluded.duration_ms, sql_ms = sql_ms + excluded.sql_ms,
                    slow_queries = slow_queries + excluded.slow_queries',
                    [now()->startOfHour()->toDateTimeString(), $request->method().' '.$route, $status, $duration, $stats['sql_ms'], $stats['slow_queries']],
                );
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
