<?php

namespace App\Http\Controllers\Resumes\Candidate;

use App\Actions\Resumes\ManageResumeGrant;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Requests\Resumes\ResumePreviewRequest;
use App\Http\Requests\Resumes\StoreResumeGrantRequest;
use App\Http\Resources\Resumes\Candidate\EmployerResumeGrantResource;
use App\Http\Resources\Resumes\Candidate\ResumeFileResponse;
use App\Http\Resources\Support\IdentifierResource;
use App\Http\Resources\Support\LinkedPageCollection;
use App\Models\Companies\Company;
use App\Queries\Resumes\EmployerResumeGrants;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        return (new IdentifierResource($grant->id))->response()->setStatusCode($grant->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $id, int $grant, ManageResumeGrant $manage): Response
    {
        $manage->revoke($request->user()->id, $id, $grant);

        return response()->noContent();
    }

    public function employerIndex(CompanyPageRequest $request, int $candidate, EmployerResumeGrants $grants): JsonResponse
    {
        $company = $this->authorizedCompany($request);
        $page = $grants->forCandidate($company, $candidate, $request->pageNumber())->appends('company_id', $company->id);

        return (new LinkedPageCollection($page, EmployerResumeGrantResource::class))->response()
            ->header('Cache-Control', 'private, no-store');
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
