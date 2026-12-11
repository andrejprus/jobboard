<?php

namespace App\Queries\Audit;

use App\Filters\BooleanSearch;
use App\Models\Audit\AuditLog;
use Illuminate\Pagination\LengthAwarePaginator;

final class AuditLogSearch
{
    public function paginate(?string $search, int $pageSize, int $page): LengthAwarePaginator
    {
        $query = AuditLog::query()->with('actor:id,name,role,is_admin,is_demo,avatar_asset_id');
        if ($search) {
            BooleanSearch::whereContains($query, 'action', $search);
        }

        return $query->latest('id')->paginate($pageSize, page: $page);
    }
}
