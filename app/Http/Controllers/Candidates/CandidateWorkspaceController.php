<?php

namespace App\Http\Controllers\Candidates;

use App\Actions\Candidates\LinkResumeAlert;
use App\Actions\Candidates\ManageCandidateWorkspace;
use App\Actions\Candidates\RenameCandidateSearch;
use App\Http\Requests\Candidates\LinkResumeAlertRequest;
use App\Http\Requests\Candidates\RenameCandidateSearchRequest;
use App\Http\Requests\Candidates\SaveCandidateSearchListMembersRequest;
use App\Http\Requests\Candidates\StoreCandidateSearchListRequest;
use App\Http\Requests\Candidates\StoreSavedCandidateSearchRequest;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Resources\Candidates\CandidateDirectoryPageResource;
use App\Http\Resources\Candidates\CandidateSearchListResource;
use App\Http\Resources\Candidates\SavedCandidateSearchResource;
use App\Queries\Candidates\CandidateDirectory;
use App\Queries\Candidates\CandidateWorkspace;
use App\Queries\Candidates\ResumeAlerts;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final readonly class CandidateWorkspaceController
{
    public function __construct(private CompanyContext $context, private ResumeAlerts $labels) {}

    public function favorites(CompanyPageRequest $request, CandidateDirectory $directory): CandidateDirectoryPageResource
    {
        $scope = $this->scope($request);
        $favorites = CandidateWorkspace::favorites($scope)->select('candidate_id');
        $page = $directory->paginate($scope->company, [], [], $request->pageNumber(), $favorites);

        return new CandidateDirectoryPageResource($page->withQueryString(), $scope->company->id);
    }

    public function saveCandidate(CompanyFilterRequest $request, ManageCandidateWorkspace $workspace, int $candidate): Response
    {
        $workspace->saveCandidate($this->scope($request), $candidate);

        return response()->noContent();
    }

    public function removeCandidate(CompanyFilterRequest $request, ManageCandidateWorkspace $workspace, int $candidate): Response
    {
        $workspace->removeCandidate($this->scope($request), $candidate);

        return response()->noContent();
    }

    public function lists(CompanyPageRequest $request): JsonResponse
    {
        $page = CandidateWorkspace::lists($this->scope($request))->orderBy('name')->orderBy('id')
            ->paginate(25, ['id', 'name'], page: $request->pageNumber());

        return CandidateSearchListResource::collection($page->withQueryString())->response()->header('Cache-Control', 'private, no-store');
    }

    public function createList(StoreCandidateSearchListRequest $request, ManageCandidateWorkspace $workspace): JsonResponse
    {
        $list = $workspace->createList($this->scope($request), $request->validated('name'));

        return (new CandidateSearchListResource($list))->response()->setStatusCode(201);
    }

    public function showList(CompanyPageRequest $request, CandidateDirectory $directory, int $list): CandidateDirectoryPageResource
    {
        $scope = $this->scope($request);
        $ids = CandidateWorkspace::listMembers($scope, $list)->select('candidate_id');
        $page = $directory->paginate($scope->company, [], [], $request->pageNumber(), $ids);

        return new CandidateDirectoryPageResource($page->withQueryString(), $scope->company->id);
    }

    public function removeList(CompanyFilterRequest $request, ManageCandidateWorkspace $workspace, int $list): Response
    {
        $workspace->removeList($this->scope($request), $list);

        return response()->noContent();
    }

    public function addListMembers(SaveCandidateSearchListMembersRequest $request, ManageCandidateWorkspace $workspace, int $list): Response
    {
        $workspace->addListMembers($this->scope($request), $list, array_map(intval(...), $request->validated('candidate_ids')));

        return response()->noContent();
    }

    public function removeListMember(CompanyFilterRequest $request, ManageCandidateWorkspace $workspace, int $list, int $candidate): Response
    {
        $workspace->removeListMember($this->scope($request), $list, $candidate);

        return response()->noContent();
    }

    public function searches(CompanyPageRequest $request): JsonResponse
    {
        $page = CandidateWorkspace::searches($this->scope($request))->latest('id')->paginate(25, page: $request->pageNumber());
        $this->labels->loadLabels($page->items());

        return SavedCandidateSearchResource::collection($page->withQueryString())->response()->header('Cache-Control', 'private, no-store');
    }

    public function search(CompanyFilterRequest $request, int $search): JsonResponse
    {
        return new SavedCandidateSearchResource($this->labels->labeled(CandidateWorkspace::search($this->scope($request), $search)))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function saveSearch(StoreSavedCandidateSearchRequest $request, ManageCandidateWorkspace $workspace): JsonResponse
    {
        $search = $workspace->saveSearch($this->scope($request), $request->validated('name'), $request->filters());

        return (new SavedCandidateSearchResource($this->labels->labeled($search)))->response()->setStatusCode(201);
    }

    public function linkAlert(LinkResumeAlertRequest $request, int $search, LinkResumeAlert $action): JsonResponse
    {
        $alert = $action->run($this->scope($request), $search);

        return (new SavedCandidateSearchResource($this->labels->labeled($alert)))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function renameSearch(RenameCandidateSearchRequest $request, int $search, RenameCandidateSearch $action): SavedCandidateSearchResource
    {
        $record = $action->execute($this->scope($request), $search, $request->validated('name'));

        return new SavedCandidateSearchResource($this->labels->labeled($record));
    }

    public function removeSearch(CompanyFilterRequest $request, ManageCandidateWorkspace $workspace, int $search): Response
    {
        $workspace->removeSearch($this->scope($request), $search);

        return response()->noContent();
    }

    private function scope(CompanyFilterRequest $request): RecruitmentScope
    {
        $actor = $request->user();
        $company = $this->context->require($actor, $request->companyId(), CompanyAccess::CANDIDATES_SEARCH);

        return new RecruitmentScope($company, $actor);
    }
}
