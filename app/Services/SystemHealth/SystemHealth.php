<?php

namespace App\Services\SystemHealth;

use App\Enums\Analytics\DashboardPeriod;
use App\Models\SystemHealth\ApiRequestMetric;
use App\Models\SystemHealth\FailedJob;
use FilesystemIterator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\MySqlConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        $inPeriod = static fn (Builder $buckets): Builder => $buckets->when($start, fn (Builder $query) => $query->where('hour', '>=', $start));
        $metrics = $inPeriod(ApiRequestMetric::query());
        $failed = FailedJob::query()->when($start, fn (Builder $query) => $query->where('failed_at', '>=', $start));
        $requests = (int) (clone $metrics)->sum('requests');
        $bucketKey = $metrics->getModel()->getQualifiedKeyName();

        return [
            'database' => $this->database(),
            'storage' => $this->storage(),
            'versions' => ['application' => config('app.version'), 'php' => PHP_VERSION, 'laravel' => app()->version()],
            'api' => [
                'requests' => $requests,
                'average_response_ms' => $requests ? round((clone $metrics)->sum('duration_ms') / $requests, 1) : null,
                'average_sql_ms' => $requests ? round((clone $metrics)->sum('sql_ms') / $requests, 1) : null,
                'slow_queries' => (int) (clone $metrics)->sum('slow_queries'),
                'error_requests' => (int) (clone $metrics)->where('status', '>=', 500)->sum('requests'),
                'routes' => (clone $metrics)->select('route')
                    ->whereDoesntHave('routeBuckets', fn (Builder $related) => $inPeriod($related)
                        ->whereColumn($related->getModel()->getQualifiedKeyName(), '<', $bucketKey))
                    ->withSum(['routeBuckets as requests' => $inPeriod], 'requests')
                    ->orderByDesc('requests')->orderBy('route')->limit(15)->get(),
                'errors' => (clone $metrics)->where('status', '>=', 500)->select(['hour', 'route', 'status', 'requests'])
                    ->orderByDesc('hour')->orderBy('route')->limit(50)->get(),
            ],
            'failed_queue_jobs' => (clone $failed)->count(),
            'queue_failures' => $failed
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
        $driver = config('database.connections.'.DB::getDefaultConnection().'.driver', 'unknown');
        try {
            $connection = DB::connection();
            $database = $connection->getDatabaseName();
            $driver = $connection->getDriverName();
            $metricTable = (new ApiRequestMetric)->getTable();
            if ($connection instanceof MySqlConnection) {
                $tables = $connection->getSchemaBuilder()->getTables($database);
                $sizes = array_column($tables, 'size');

                return [
                    'driver' => $driver,
                    'status' => in_array($connection->getTablePrefix().$metricTable, array_column($tables, 'name'), true) ? 'ok' : 'error',
                    'size_bytes' => $sizes === [] || in_array(null, $sizes, true) ? null : array_sum($sizes),
                ];
            }

            return [
                'driver' => $driver,
                'status' => Schema::hasTable($metricTable) ? 'ok' : 'error',
                'size_bytes' => $driver === 'sqlite' && is_file($database) ? @filesize($database) : null,
            ];
        } catch (Throwable) {
            return ['driver' => $driver, 'status' => 'unavailable', 'size_bytes' => null];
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
