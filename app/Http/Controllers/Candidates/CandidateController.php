<?php

namespace App\Http\Controllers\Candidates;

use App\Actions\Candidates\InviteCandidate;
use App\Actions\Candidates\MatchCandidates;
use App\Actions\Candidates\ViewCandidateProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Candidates\CandidateDirectoryRequest;
use App\Http\Requests\Candidates\InviteCandidateRequest;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Resources\Candidates\CandidateDirectoryResource;
use App\Http\Resources\Candidates\CandidateMatchResource;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Candidates\CandidateDirectory;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\JsonResponse;

class CandidateController extends Controller
{
    public function index(CandidateDirectoryRequest $request, CandidateDirectory $directory): JsonResponse
    {
        $data = $request->validated();
        $company = $this->company($request->user(), $request->companyId());
        $candidates = $directory->paginate($company, $data, $request->location(), $request->pageNumber())->withQueryString();

        return response()->json($candidates->through(
            fn (User $candidate) => new CandidateDirectoryResource($candidate, companyId: $company->id),
        ));
    }

    public function match(CompanyPageRequest $request, string $id, MatchCandidates $match): JsonResponse|CandidateMatchResource
    {
        $matches = $match->handle($request->user(), $id, $request->companyId(), $request->pageNumber());
        if ($matches === null) {
            return response()->json(['message' => __('jobboard_messages.match_job_forbidden')], 403);
        }

        return new CandidateMatchResource($matches);
    }

    public function show(CompanyFilterRequest $request, int $candidate, ViewCandidateProfile $view): CandidateDirectoryResource
    {
        $actor = $request->user();
        $company = $this->company($actor, $request->companyId());
        $profile = $view($actor, $company, $candidate);

        return new CandidateDirectoryResource($profile, detailed: true, companyId: $company->id);
    }

    public function publicShow(int $candidate, CandidateDirectory $directory): CandidateDirectoryResource
    {
        return new CandidateDirectoryResource($directory->details(null, $candidate), employer: false, detailed: true);
    }

    public function invite(InviteCandidateRequest $request, int $candidate, CandidateDirectory $directory, InviteCandidate $invite): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $job = $directory->job($data['job_id']);
        $company = $this->company($actor, $request->companyId(), $job);
        abort_unless($company && CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_VIEW, $job->id), 403);

        return response()->json(
            ['data' => ['candidate_id' => $candidate, 'job_id' => $job->id]],
            $invite($actor, $company, $job, $candidate) ? 201 : 200,
        );
    }

    private function company(User $user, ?int $companyId, ?JobListing $job = null): ?Company
    {
        if ($job && $companyId !== null && $companyId !== (int) $job->company_id) {
            abort(403);
        }

        $company = $job?->company ?? CompanyAccess::resolve($user, $companyId);
        $allowed = $company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH, $job?->id);
        abort_unless($allowed || $job !== null, 403, __('jobboard_messages.candidate_search_company_required'));

        return $allowed ? $company : null;
    }
}
