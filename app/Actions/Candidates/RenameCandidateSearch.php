<?php

namespace App\Actions\Candidates;

use App\Models\Notifications\ResumeAlert;
use App\Queries\Candidates\CandidateWorkspace;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;

final class RenameCandidateSearch
{
    public function execute(RecruitmentScope $scope, int $id, string $name): ResumeAlert
    {
        return DB::transaction(function () use ($scope, $id, $name): ResumeAlert {
            $search = CandidateWorkspace::searches($scope)->lockForUpdate()->findOrFail($id);
            $search->update(['name' => $name]);

            return $search;
        }, attempts: 3);
    }
}
