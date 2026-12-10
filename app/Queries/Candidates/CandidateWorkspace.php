<?php

namespace App\Queries\Candidates;

use App\Models\Notifications\ResumeAlert;
use App\Models\Skills\Skill;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CandidateWorkspace
{
    public static function favorites(RecruitmentScope $scope): Builder
    {
        return DB::table('recruitment_saved_candidates')->where([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
        ]);
    }

    public static function lists(RecruitmentScope $scope): Builder
    {
        return DB::table('recruitment_candidate_lists')->where([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
        ]);
    }

    public static function listMembers(RecruitmentScope $scope, int $list): Builder
    {
        abort_unless(self::lists($scope)->where('id', $list)->exists(), 404);

        return DB::table('recruitment_candidate_list_members')->where('list_id', $list);
    }

    /** @return EloquentBuilder<ResumeAlert> */
    public static function searches(RecruitmentScope $scope): EloquentBuilder
    {
        return ResumeAlert::query()->where(['company_id' => $scope->company->id, 'user_id' => $scope->actor->id]);
    }

    public static function search(RecruitmentScope $scope, int $search): ResumeAlert
    {
        $record = self::searches($scope)->findOrFail($search);
        $ids = $record->search_criteria['skills'] ?? [];
        $record->setRelation('skills', $ids === [] ? collect() : Skill::query()->whereKey($ids)->orderBy('name')->get(['id', 'name']));

        return $record;
    }
}
