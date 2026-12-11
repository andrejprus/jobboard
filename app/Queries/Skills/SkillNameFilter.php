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
            BooleanSearch::whereContainsAny($matches, [$matches->qualifyColumn('name')], $terms);
            $matches->orWhereIn($matches->getModel()->getQualifiedKeyName(), SkillSynonym::matchingSkills($terms));
            $matches->orWhereHas('referenceEntry', function (Builder $reference) use ($terms): void {
                BooleanSearch::whereContainsAny($reference, [$reference->qualifyColumn('search_terms')], $terms);
                $reference->orWhereHas('sourceRecords', fn (Builder $source) => BooleanSearch::whereContainsAny(
                    $source, [$source->qualifyColumn('search_terms')], $terms,
                ));
            });
        });
    }
}
