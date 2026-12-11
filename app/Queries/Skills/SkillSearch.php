<?php

namespace App\Queries\Skills;

use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Collection;

final class SkillSearch
{
    /** @return Collection<int, Skill> */
    public function search(?string $term): Collection
    {
        $term = trim($term ?? '');

        return Skill::query()->visibleForDiscovery()->with('referenceEntry:id,kind,native_id,labels')
            ->when($term !== '', fn ($query) => SkillNameFilter::apply($query, [$term]))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'created_at', 'updated_at']);
    }
}
