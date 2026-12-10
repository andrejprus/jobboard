<?php

namespace App\Queries\Skills;

use App\Filters\BooleanSearch;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use Illuminate\Database\Eloquent\Builder;

final class SkillNameFilter
{
    /**
     * @param  Builder<Skill>  $skills
     * @param  list<string>  $terms
     */
    public static function apply(Builder $skills, array $terms): void
    {
        $aliases = array_unique(array_map(SkillSynonym::normalize(...), $terms));

        $skills->where(function (Builder $matches) use ($terms, $aliases): void {
            BooleanSearch::whereContainsAny($matches, ['skills.name'], $terms);
            $matches->orWhereHas('synonyms', function (Builder $query) use ($aliases): void {
                $query->where(function (Builder $names) use ($aliases): void {
                    foreach ($aliases as $alias) {
                        BooleanSearch::whereContains($names, 'skill_synonyms.normalized_name', $alias, 'or');
                    }
                });
            });
        });
    }
}
