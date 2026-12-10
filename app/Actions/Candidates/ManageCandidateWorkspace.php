<?php

namespace App\Actions\Candidates;

use App\Models\Notifications\ResumeAlert;
use App\Queries\Candidates\CandidateWorkspace;
use App\Services\Recruitment\RecruitmentScope;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ManageCandidateWorkspace
{
    public function saveCandidate(RecruitmentScope $scope, int $candidate): void
    {
        CandidateVisibility::query($scope->company)->whereKey($candidate)->firstOrFail(['users.id']);
        CandidateWorkspace::favorites($scope)->insertOrIgnore([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
            'candidate_id' => $candidate, 'created_at' => now(),
        ]);
    }

    public function removeCandidate(RecruitmentScope $scope, int $candidate): void
    {
        CandidateWorkspace::favorites($scope)->where('candidate_id', $candidate)->delete();
    }

    public function createList(RecruitmentScope $scope, string $name): stdClass
    {
        $id = CandidateWorkspace::lists($scope)->insertGetId([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
            'name' => $name, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (object) ['id' => $id, 'name' => $name];
    }

    public function removeList(RecruitmentScope $scope, int $list): void
    {
        abort_unless(CandidateWorkspace::lists($scope)->where('id', $list)->delete() === 1, 404);
    }

    /** @param list<int> $candidates */
    public function addListMembers(RecruitmentScope $scope, int $list, array $candidates): void
    {
        DB::transaction(function () use ($scope, $list, $candidates): void {
            $members = CandidateWorkspace::listMembers($scope, $list);
            abort_unless(CandidateVisibility::query($scope->company)->whereKey($candidates)->count() === count($candidates), 404);

            $members->insertOrIgnore(array_map(fn (int $id): array => ['list_id' => $list, 'candidate_id' => $id], $candidates));
        }, attempts: 3);
    }

    public function removeListMember(RecruitmentScope $scope, int $list, int $candidate): void
    {
        CandidateWorkspace::listMembers($scope, $list)->where('candidate_id', $candidate)->delete();
    }

    public function saveSearch(RecruitmentScope $scope, string $name, array $filters): ResumeAlert
    {
        return CandidateWorkspace::searches($scope)->create([
            'company_id' => $scope->company->id, 'user_id' => $scope->actor->id,
            'name' => $name, 'search_criteria' => $filters,
        ]);
    }

    public function removeSearch(RecruitmentScope $scope, int $search): void
    {
        CandidateWorkspace::searches($scope)->findOrFail($search)->delete();
    }
}
