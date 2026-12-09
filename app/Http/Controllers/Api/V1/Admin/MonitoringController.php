<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\SecurityEventResource;
use App\Models\SecurityEvent;
use App\Support\Admin\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class MonitoringController
{
    public function show(AdminFilters $request, SystemHealth $health): JsonResponse
    {
        return response()->json(['data' => $health->read($request->validated('period', 'today'))]);
    }

    public function backup(SystemHealth $health): JsonResponse
    {
        return response()->json(['data' => $health->backupStatus()]);
    }

    public function security(AdminFilters $request): AnonymousResourceCollection
    {
        $events = SecurityEvent::query()->latest('created_at')->latest('id');
        if ($type = $request->validated('status')) {
            $events->where('type', $type);
        }

        return SecurityEventResource::collection($events->paginate($request->pageSize())->withQueryString());
    }
}
