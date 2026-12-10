<?php

namespace App\Http\Controllers\SystemHealth\Admin;

use App\Enums\Analytics\DashboardPeriod;
use App\Http\Requests\Security\SearchSecurityEventsRequest;
use App\Http\Requests\SystemHealth\ShowSystemHealthRequest;
use App\Http\Resources\Security\Admin\SecurityEventResource;
use App\Http\Resources\SystemHealth\Admin\BackupStatusResource;
use App\Http\Resources\SystemHealth\Admin\MonitoringResource;
use App\Queries\Security\SecurityEvents;
use App\Services\SystemHealth\SystemHealth;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MonitoringController
{
    public function show(ShowSystemHealthRequest $request, SystemHealth $health): MonitoringResource
    {
        return new MonitoringResource($health->read(DashboardPeriod::from($request->validated('period', DashboardPeriod::Today->value))));
    }

    public function backup(SystemHealth $health): BackupStatusResource
    {
        return new BackupStatusResource($health->backupStatus());
    }

    public function security(SearchSecurityEventsRequest $request, SecurityEvents $events): AnonymousResourceCollection
    {
        $page = $events->paginate($request->validated('status'), $request->pageSize(), $request->pageNumber());

        return SecurityEventResource::collection($page->appends($request->validated()));
    }
}
