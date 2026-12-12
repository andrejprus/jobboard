<?php

namespace App\Queries\Candidates;

use App\Models\Candidates\RecruitmentCandidateList;
use App\Models\Candidates\RecruitmentCandidateListMember;
use App\Models\Candidates\RecruitmentSavedCandidate;
use App\Models\Notifications\ResumeAlert;
use App\Models\Skills\Skill;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;

final class CandidateWorkspace
{
    /** @return Builder<RecruitmentSavedCandidate> */
    public static function favorites(RecruitmentScope $scope): Builder
    {
        return RecruitmentSavedCandidate::query()->where([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
        ]);
    }

    /** @return Builder<RecruitmentCandidateList> */
    public static function lists(RecruitmentScope $scope): Builder
    {
        return RecruitmentCandidateList::query()->where([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
        ]);
    }

    /** @return Builder<RecruitmentCandidateListMember> */
    public static function listMembers(RecruitmentScope $scope, int $list): Builder
    {
        $owned = self::lists($scope)->findOrFail($list);

        return RecruitmentCandidateListMember::query()->whereBelongsTo($owned, 'candidateList');
    }

    /** @return Builder<ResumeAlert> */
    public static function searches(RecruitmentScope $scope): Builder
    {
        return ResumeAlert::query()->where(['company_id' => $scope->company->id, 'user_id' => $scope->actor->id]);
    }

    public static function search(RecruitmentScope $scope, int $search): ResumeAlert
    {
        $record = self::searches($scope)->findOrFail($search);
        $ids = $record->search_criteria['skills'] ?? [];
        $record->setRelation('skills', $ids === [] ? collect() : Skill::query()->visibleForDiscovery()->whereKey($ids)
            ->with('referenceEntry:id,kind,native_id,labels')->orderBy('id')->get(['id', 'name'])
            ->each(static function (Skill $skill): void {
                $skill->name = ReferenceCatalog::label($skill->getRelation('referenceEntry') ?? $skill, app()->getLocale(), fallbackName: $skill->name);
            }));

        return $record;
    }
}
