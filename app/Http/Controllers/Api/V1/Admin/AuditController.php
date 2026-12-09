<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\AuditLogResource;
use App\Models\AuditLog;
use App\Support\BooleanSearch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class AuditController
{
    public function index(AdminFilters $request): AnonymousResourceCollection
    {
        $query = AuditLog::query();
        if ($search = $request->validated('search')) {
            BooleanSearch::whereContains($query, 'action', $search);
        }

        return AuditLogResource::collection($query->latest('id')->paginate($request->pageSize())->withQueryString());
    }
}
