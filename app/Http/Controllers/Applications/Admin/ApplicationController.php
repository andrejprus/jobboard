<?php

namespace App\Http\Controllers\Applications\Admin;

use App\Http\Requests\Applications\SearchAdminApplicationsRequest;
use App\Http\Resources\Applications\Admin\ApplicationAdminResource;
use App\Queries\Applications\AdminApplications;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ApplicationController
{
    public function index(SearchAdminApplicationsRequest $request, AdminApplications $applications): AnonymousResourceCollection
    {
        $filters = $request->validated();

        return ApplicationAdminResource::collection($applications->page($filters, $request->pageSize())->appends($filters));
    }
}
