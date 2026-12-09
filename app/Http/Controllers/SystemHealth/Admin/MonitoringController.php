<?php

namespace App\Http\Controllers\SystemHealth\Admin;

use App\Http\Requests\Security\SearchSecurityEventsRequest;
use App\Http\Requests\SystemHealth\ShowSystemHealthRequest;
use App\Http\Resources\Security\Admin\SecurityEventResource;
use App\Queries\Security\SecurityEvents;
use App\Services\SystemHealth\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MonitoringController
{
    public function show(ShowSystemHealthRequest $request, SystemHealth $health): JsonResponse
    {
        return response()->json(['data' => $health->read($request->validated('period', 'today'))]);
    }

    public function backup(SystemHealth $health): JsonResponse
    {
        return response()->json(['data' => $health->backupStatus()]);
    }

    public function security(SearchSecurityEventsRequest $request, SecurityEvents $events): AnonymousResourceCollection
    {
        $page = $events->paginate($request->validated('status'), $request->pageSize(), $request->pageNumber());

        return SecurityEventResource::collection($page->appends($request->validated()));
    }
}
