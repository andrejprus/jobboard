<?php

namespace App\Queries\JobCategories;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\OccupationSynonym;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Pagination\LengthAwarePaginator;

final class OccupationSynonyms
{
    public function entry(int $id): ReferenceEntry
    {
        return ReferenceEntry::query()->whereIn('kind', [ReferenceKind::Professions, ReferenceKind::Positions])->whereDoesntHave('merge')->findOrFail($id);
    }

    /** @return LengthAwarePaginator<int, OccupationSynonym> */
    public function page(int $entry, string $locale, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->entry($entry)->synonyms()->where('locale', $locale)
            ->orderByDesc('id')->paginate($perPage, page: $page);
    }
}
