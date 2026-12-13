<?php

namespace App\Http\Controllers\Applications;

use App\Actions\Applications\SubmitApplication;
use App\Data\Applications\ApplicationSubmission;
use App\Enums\Applications\ApplicationSubmissionFailure;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\LegacyApplicationPageRequest;
use App\Http\Requests\Applications\SubmitApplicationRequest;
use App\Http\Resources\Applications\ApplicationSummaryResource;
use App\Http\Resources\Applications\Employer\JobApplicationsResource;
use App\Http\Resources\Applications\SubmittedApplicationResource;
use App\Http\Resources\Support\MessageResource;
use App\Http\Resources\Support\UnwrappedResourceCollection;
use App\Queries\Applications\LegacyApplications;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\Paginator;

class ApplicationController extends Controller
{
    public function employerIndex(LegacyApplicationPageRequest $request, LegacyApplications $applications): JsonResponse
    {
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $request->companyId());

        if (! $company || ! CompanyAccess::hasAbility($user, $company, CompanyAccess::APPLICATIONS_VIEW)) {
            return (new MessageResource(__('jobboard_messages.company_profile_missing')))->response()->setStatusCode(403);
        }

        $page = $applications->employerJobs($user, $company, $request->pageNumber(), $request->pageSize(), $request->safe()->nullableInteger('job_id'));

        return $this->legacyPage($request, $page, JobApplicationsResource::class);
    }

    public function seekerIndex(LegacyApplicationPageRequest $request, LegacyApplications $applications): JsonResponse
    {
        $page = $applications->seekerApplications($request->user(), $request->pageNumber(), $request->pageSize(), $request->safe()->nullableInteger('job_id'));

        return $this->legacyPage($request, $page, ApplicationSummaryResource::class);
    }

    private function legacyPage(LegacyApplicationPageRequest $request, Paginator $page, string $resource): JsonResponse
    {
        $response = (new UnwrappedResourceCollection($page->getCollection(), $resource))->response($request);
        $next = $page->appends($request->safe()->except(['page']))->nextPageUrl();
        if ($next !== null) {
            $response->header('Link', '<'.$next.'>; rel="next"');
        }

        return $response;
    }

    public function store(SubmitApplicationRequest $request, string $id, SubmitApplication $submit): JsonResponse
    {
        $data = ApplicationSubmission::fromValidated($request->safe()->except(['resume', 'resume_file', 'idempotency_key']), $request->resumeSource());
        $result = $submit->handle($request->user(), $id, $data, $request->validated('idempotency_key'));

        return match ($result) {
            ApplicationSubmissionFailure::Closed => (new MessageResource(__('jobboard_validation.applications_closed')))->response()->setStatusCode(422)
                ->header('X-Error-Code', 'jobboard_validation.applications_closed'),
            ApplicationSubmissionFailure::External => (new MessageResource(__('jobboard_validation.applications_external')))->response()->setStatusCode(422)
                ->header('X-Error-Code', 'jobboard_validation.applications_external'),
            ApplicationSubmissionFailure::Duplicate => (new MessageResource(__('jobboard_messages.application_duplicate')))->response()->setStatusCode(409)
                ->header('X-Error-Code', 'jobboard_messages.application_duplicate'),
            default => (new SubmittedApplicationResource($result))->response()->setStatusCode(201),
        };
    }
}
