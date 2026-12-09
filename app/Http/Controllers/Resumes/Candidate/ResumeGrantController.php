<?php

namespace App\Http\Controllers\Resumes\Candidate;

use App\Actions\Resumes\ManageResumeGrant;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Resumes\ResumePreviewRequest;
use App\Http\Requests\Resumes\StoreResumeGrantRequest;
use App\Http\Resources\Resumes\Candidate\EmployerResumeGrantResource;
use App\Http\Resources\Resumes\Candidate\ResumeFileResponse;
use App\Models\Companies\Company;
use App\Queries\Resumes\EmployerResumeGrants;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeGrantController
{
    public function store(StoreResumeGrantRequest $request, int $id, ManageResumeGrant $manage): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $hiddenCompanyIds = CandidatePrivacy::read($user)['hidden_company_ids'];
        $grant = $manage->grant($user->id, $id, (int) $data['company_id'], (int) $data['version_id'], $hiddenCompanyIds);

        return response()->json(['data' => ['id' => $grant->id]], $grant->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $id, int $grant, ManageResumeGrant $manage): Response
    {
        $manage->revoke($request->user()->id, $id, $grant);

        return response()->noContent();
    }

    public function employerIndex(CompanyFilterRequest $request, int $candidate, EmployerResumeGrants $grants): AnonymousResourceCollection
    {
        return EmployerResumeGrantResource::collection($grants->forCandidate($this->authorizedCompany($request), $candidate));
    }

    public function employerDownload(
        ResumePreviewRequest $request,
        int $grant,
        EmployerResumeGrants $grants,
        ResumeFileResponse $files,
        ManageResumeGrant $manage,
    ): Response|StreamedResponse {
        $company = $this->authorizedCompany($request);
        $version = $grants->find($company, $grant)->version;
        $preview = $request->preview() && in_array($version->format, ['html', 'pdf', 'docx'], true);
        $response = $files->download($version, $preview);
        $manage->recordAccess($request->user(), $company, $version, $preview);

        return $response;
    }

    private function authorizedCompany(CompanyFilterRequest $request): Company
    {
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $request->companyId());
        abort_unless($company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return $company;
    }
}
