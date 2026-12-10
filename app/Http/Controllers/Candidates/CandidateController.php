<?php

namespace App\Http\Controllers\Candidates;

use App\Actions\Candidates\InviteCandidate;
use App\Actions\Candidates\MatchCandidates;
use App\Actions\Candidates\ViewCandidateProfile;
use App\Exceptions\ApiProblem;
use App\Http\Controllers\Controller;
use App\Http\Requests\Candidates\CandidateDirectoryRequest;
use App\Http\Requests\Candidates\InviteCandidateRequest;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Companies\CompanyPageRequest;
use App\Http\Resources\Candidates\CandidateDirectoryPageResource;
use App\Http\Resources\Candidates\CandidateEmployerResource;
use App\Http\Resources\Candidates\CandidateInvitationJobResource;
use App\Http\Resources\Candidates\CandidateInvitationResource;
use App\Http\Resources\Candidates\CandidateMatchResource;
use App\Http\Resources\Candidates\CandidatePublicResource;
use App\Http\Resources\Support\MessageResource;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Candidates\CandidateDirectory;
use App\Queries\Candidates\CandidateInvitationJobs;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CandidateController extends Controller
{
    public function index(CandidateDirectoryRequest $request, CandidateDirectory $directory): CandidateDirectoryPageResource
    {
        $data = $request->validated();
        $company = $this->company($request->user(), $request->companyId());
        $candidates = $request->routeIs('audience.employer.candidate-search')
            ? $directory->search(new RecruitmentScope($company, $request->user()), $data, $request->location(), $request->pageNumber())
            : $directory->paginate($company, $data, $request->location(), $request->pageNumber());

        return new CandidateDirectoryPageResource($candidates->withQueryString(), $company->id);
    }

    public function match(CompanyPageRequest $request, string $id, MatchCandidates $match): JsonResponse|CandidateMatchResource
    {
        $matches = $match->handle($request->user(), $id, $request->companyId(), $request->pageNumber());
        if ($matches === null) {
            return (new MessageResource(__('jobboard_messages.match_job_forbidden')))->response()->setStatusCode(403);
        }

        return new CandidateMatchResource($matches);
    }

    public function show(CompanyFilterRequest $request, int $candidate, ViewCandidateProfile $view): CandidateEmployerResource
    {
        $actor = $request->user();
        $company = $this->company($actor, $request->companyId());
        $profile = $view($actor, $company, $candidate);

        return new CandidateEmployerResource($profile, $company->id);
    }

    public function publicShow(Request $request, int $candidate, CandidateDirectory $directory): CandidatePublicResource
    {
        return new CandidatePublicResource($directory->details(null, $candidate, $request->user('sanctum')));
    }

    public function invitationJobs(CompanyPageRequest $request, int $candidate, CandidateInvitationJobs $jobs): JsonResponse
    {
        $actor = $request->user();
        $company = $this->company($actor, $request->companyId());
        $page = $jobs->forCandidate(new RecruitmentScope($company, $actor), $candidate, $request->pageNumber());

        return CandidateInvitationJobResource::collection($page->withQueryString())->response()->header('Cache-Control', 'private, no-store');
    }

    public function invite(InviteCandidateRequest $request, int $candidate, CandidateDirectory $directory, InviteCandidate $invite): JsonResponse
    {
        $data = $request->validated();
        $actor = $request->user();
        $job = $directory->job($data['job_id']);
        $company = $this->company($actor, $request->companyId(), $job);
        abort_unless($company && CompanyAccess::allows($actor, $company, CompanyAccess::JOBS_VIEW, $job->id), 403);

        $sent = $invite($actor, $company, $job, $candidate);

        return (new CandidateInvitationResource($candidate, $job->id))->response()->setStatusCode($sent ? 201 : 200);
    }

    private function company(User $user, ?int $companyId, ?JobListing $job = null): ?Company
    {
        if ($job && $companyId !== null && $companyId !== (int) $job->company_id) {
            abort(403);
        }

        $company = $job?->company ?? CompanyAccess::resolve($user, $companyId);
        $allowed = $company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH, $job?->id);
        ApiProblem::unless($allowed || $job !== null, 403, 'jobboard_messages.candidate_search_company_required');

        return $allowed ? $company : null;
    }
}
