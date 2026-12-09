<?php

namespace App\Queries\Skills;

use App\Filters\BooleanSearch;
use App\Models\Skills\Skill;
use App\Queries\JobCategories\NativeReferences;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class SkillSearch
{
    /** @return Collection<int, Skill> */
    public function search(?string $term): Collection
    {
        $term = trim($term ?? '');

        return Skill::query()->whereIn('id', NativeReferences::active(DB::table('skills'), 'skills', 'skills')->select('id'))
            ->when($term !== '', fn ($query) => BooleanSearch::whereContains($query, 'name', $term))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'created_at', 'updated_at']);
    }
}
