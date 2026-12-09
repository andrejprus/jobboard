<?php

namespace App\Queries\Audit;

use App\Filters\BooleanSearch;
use App\Models\Audit\AuditLog;
use Illuminate\Pagination\LengthAwarePaginator;

final class AuditLogSearch
{
    public function paginate(?string $search, int $pageSize, int $page): LengthAwarePaginator
    {
        $query = AuditLog::query();
        if ($search) {
            BooleanSearch::whereContains($query, 'action', $search);
        }

        return $query->latest('id')->paginate($pageSize, page: $page);
    }
}
