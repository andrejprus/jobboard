<?php

namespace App\Http\Resources\SystemHealth\Admin;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class MonitoringResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        $api = $data['api'];

        return [
            'database' => new StorageStateResource($data['database']),
            'storage' => new StorageStateResource($data['storage']),
            'versions' => Arr::only($data['versions'], ['application', 'php', 'laravel']),
            'api' => [
                ...Arr::only($api, ['requests', 'average_response_ms', 'average_sql_ms', 'slow_queries', 'error_requests']),
                'routes' => $api['routes']->map(fn (object $row) => [
                    'route' => $row->route, 'requests' => $row->requests,
                ])->all(),
                'errors' => $api['errors']->map(fn (object $row) => [
                    'route' => $row->route, 'hour' => ApiDate::iso($row->hour),
                    'status' => $row->status, 'requests' => $row->requests,
                ])->all(),
            ],
            'failed_queue_jobs' => $data['failed_queue_jobs'],
            'queue_failures' => $data['queue_failures']->map(fn (object $row) => [
                'id' => $row->id, 'queue' => $row->queue, 'failed_at' => ApiDate::iso($row->failed_at),
            ])->all(),
            'backup' => new BackupStatusResource($data['backup']),
        ];
    }
}
