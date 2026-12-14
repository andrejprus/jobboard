<?php

namespace App\Http\Controllers\Applications\Admin;

use App\Enums\Applications\ApplicationStatus;
use App\Http\Requests\Applications\SearchAdminApplicationsRequest;
use App\Http\Resources\Applications\Admin\ApplicationAdminDetailResource;
use App\Http\Resources\Applications\Admin\ApplicationAdminResource;
use App\Queries\Applications\AdminApplications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ApplicationController
{
    public function index(SearchAdminApplicationsRequest $request, AdminApplications $applications): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $status = isset($filters['status']) ? ApplicationStatus::from($filters['status']) : null;

        [$page, $counts] = $applications->page($filters, $request->pageSize(), $status);

        return ApplicationAdminResource::collection($page->appends($filters))->additional(['meta' => ['status_counts' => $counts]]);
    }

    public function show(int $application, AdminApplications $applications): JsonResponse
    {
        return (new ApplicationAdminDetailResource($applications->details($application)))
            ->response()->header('Cache-Control', 'private, no-store');
    }
}
