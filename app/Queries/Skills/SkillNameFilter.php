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
        $skills->where(function (Builder $matches) use ($terms): void {
            BooleanSearch::whereContainsAny($matches, ['skills.name'], $terms);
            $matches->orWhereIn('skills.id', SkillSynonym::matchingSkills($terms));
        });
    }
}
