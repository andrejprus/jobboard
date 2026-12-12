<?php

namespace App\Queries\Audit;

use App\Filters\BooleanSearch;
use App\Models\Audit\AuditLog;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class AuditLogSearch
{
    /** @return LengthAwarePaginator<int, AuditLog> */
    public function paginate(?string $search, int $pageSize, int $page, ?int $referenceId = null): LengthAwarePaginator
    {
        $query = AuditLog::query()->with('actor:id,name,role,is_admin,is_demo,avatar_asset_id');
        if ($referenceId !== null) {
            $entry = ReferenceEntry::query()->findOrFail($referenceId, ['id', 'kind', 'native_id']);
            $query->where(static fn (Builder $events) => $events
                ->where(static fn (Builder $fields) => $fields
                    ->whereIn('action', ['reference.created', 'reference.updated'])
                    ->where('meta->kind', $entry->kind)
                    ->where('meta->entry_id', $entry->native_id ?? $entry->id))
                ->orWhere(static fn (Builder $links) => $links
                    ->whereIn('action', ['reference.occupation_links_updated', 'reference.occupation_alias_updated'])
                    ->where('meta->entry_id', $entry->id))
                ->orWhere(static fn (Builder $merge) => $merge->where('action', 'reference.occupation_merged')
                    ->where(static fn (Builder $ids) => $ids->where('meta->entry_id', $entry->id)->orWhere('meta->canonical_id', $entry->id))));
        }
        if ($search) {
            BooleanSearch::whereContains($query, 'action', $search);
        }

        return $query->latest('id')->paginate($pageSize, page: $page);
    }
}
