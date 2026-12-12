<?php

namespace App\Http\Controllers\Audit\Admin;

use App\Http\Requests\Audit\SearchAuditLogRequest;
use App\Http\Resources\Audit\Admin\AuditLogResource;
use App\Queries\Audit\AuditLogSearch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class AuditController
{
    public function index(SearchAuditLogRequest $request, AuditLogSearch $logs): AnonymousResourceCollection
    {
        return AuditLogResource::collection(
            $logs->paginate($request->validated('search'), $request->pageSize(), $request->pageNumber(), $request->safe()->nullableInteger('reference_id'))->appends($request->validated()),
        );
    }
}
