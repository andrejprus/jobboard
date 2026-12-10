<?php

namespace App\Http\Controllers\Administration\Admin;

use App\Http\Requests\Administration\DashboardFiltersRequest;
use App\Http\Resources\Administration\Admin\DashboardFiltersResource;
use App\Http\Resources\Administration\Admin\DashboardResource;
use App\Queries\Administration\DashboardOverview;

final class DashboardController
{
    public function filters(DashboardOverview $dashboard): DashboardFiltersResource
    {
        return new DashboardFiltersResource($dashboard->filters());
    }

    public function __invoke(DashboardFiltersRequest $request, DashboardOverview $dashboard): DashboardResource
    {
        return new DashboardResource($dashboard->read(
            $request->validated(), $request->location(), $request->user()->can('admin.technical'),
        ));
    }
}
