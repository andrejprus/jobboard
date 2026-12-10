<?php

namespace App\Services\SystemHealth;

use App\Enums\Analytics\DashboardPeriod;
use FilesystemIterator;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

final class SystemHealth
{
    public function read(DashboardPeriod $period = DashboardPeriod::Today): array
    {
        $start = match ($period) {
            DashboardPeriod::Week => now()->startOfWeek(),
            DashboardPeriod::Month => now()->startOfMonth(),
            DashboardPeriod::Year => now()->startOfYear(),
            DashboardPeriod::All => null,
            DashboardPeriod::Today => now()->startOfDay(),
        };
        $metrics = DB::table('api_request_metrics')->when($start, fn ($q) => $q->where('hour', '>=', $start));
        $totals = (clone $metrics)->selectRaw('SUM(requests) AS requests, SUM(duration_ms) AS duration, SUM(sql_ms) AS sql_ms, SUM(slow_queries) AS slow_queries')->first();

        return [
            'database' => $this->database(),
            'storage' => $this->storage(),
            'versions' => ['application' => config('app.version'), 'php' => PHP_VERSION, 'laravel' => app()->version()],
            'api' => [
                'requests' => (int) $totals->requests,
                'average_response_ms' => $totals->requests ? round($totals->duration / $totals->requests, 1) : null,
                'average_sql_ms' => $totals->requests ? round($totals->sql_ms / $totals->requests, 1) : null,
                'slow_queries' => (int) $totals->slow_queries,
                'error_requests' => (int) (clone $metrics)->where('status', '>=', 500)->sum('requests'),
                'routes' => (clone $metrics)->selectRaw('route, SUM(requests) AS requests')
                    ->groupBy('route')->orderByDesc('requests')->orderBy('route')->limit(15)->get(),
                'errors' => (clone $metrics)->where('status', '>=', 500)->select(['hour', 'route', 'status', 'requests'])
                    ->orderByDesc('hour')->orderBy('route')->limit(50)->get(),
            ],
            'failed_queue_jobs' => DB::table('failed_jobs')->when($start, fn ($q) => $q->where('failed_at', '>=', $start))->count(),
            'queue_failures' => DB::table('failed_jobs')->when($start, fn ($q) => $q->where('failed_at', '>=', $start))
                ->orderByDesc('failed_at')->limit(20)->get(['id', 'queue', 'failed_at']),
            'backup' => $this->backupStatus(),
        ];
    }

    public function backupStatus(): array
    {
        return ['scheduled' => false, 'managed_restore_points' => 0];
    }

    private function database(): array
    {
        try {
            $check = DB::selectOne('PRAGMA quick_check(1)');
            $connection = DB::connection();
            $database = $connection->getDatabaseName();

            return [
                'driver' => $connection->getDriverName(),
                'status' => ($check->quick_check ?? null) === 'ok' ? 'ok' : 'error',
                'size_bytes' => is_file($database) ? @filesize($database) : null,
            ];
        } catch (Throwable) {
            return ['driver' => 'sqlite', 'status' => 'unavailable', 'size_bytes' => null];
        }
    }

    private function storage(): array
    {
        $private = config('filesystems.disks.local.root');

        if (! is_string($private) || ! is_dir($private) || ! is_readable($private)) {
            return ['status' => 'unavailable', 'size_bytes' => null];
        }

        try {
            $size = 0;
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($private, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->isFile() && ! $file->isLink()) {
                    $size += $file->getSize();
                }
            }

            return ['status' => is_writable($private) ? 'ok' : 'read_only', 'size_bytes' => $size];
        } catch (Throwable) {
            return ['status' => 'unavailable', 'size_bytes' => null];
        }
    }
}
