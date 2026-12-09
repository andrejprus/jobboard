<?php

namespace App\Http\Controllers\Administration\Admin;

use App\Http\Requests\Administration\DashboardFiltersRequest;
use App\Queries\Administration\DashboardOverview;
use Illuminate\Http\JsonResponse;

final class DashboardController
{
    public function filters(DashboardOverview $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->filters()]);
    }

    public function __invoke(DashboardFiltersRequest $request, DashboardOverview $dashboard): JsonResponse
    {
        return response()->json(['data' => $dashboard->read(
            $request->validated(), $request->location(), $request->user()->can('admin.technical'),
        )]);
    }
}
