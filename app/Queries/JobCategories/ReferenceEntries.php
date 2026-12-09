<?php

namespace App\Queries\JobCategories;

use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class ReferenceEntries
{
    public function __construct(private ReferenceCatalog $catalog) {}

    public function paginate(string $kind, int $pageSize, int $page, bool $includeInactive = false, ?int $parentId = null): LengthAwarePaginator
    {
        return $this->catalog->entries($kind, $includeInactive)
            ->when($parentId !== null, fn ($query) => $query->where('registry.parent_id', $parentId))
            ->paginate($pageSize, page: $page);
    }

    public function defaultLocale(): ?string
    {
        return DB::table('managed_languages')->where('is_default', true)->value('code');
    }
}
