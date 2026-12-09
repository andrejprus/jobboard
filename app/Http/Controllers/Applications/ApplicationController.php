<?php

namespace App\Http\Controllers\Applications;

use App\Actions\Applications\SubmitApplication;
use App\Data\Applications\ApplicationSubmission;
use App\Data\Applications\ApplicationSubmissionFailure;
use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\SubmitApplicationRequest;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Resources\Applications\ApplicationSummaryResource;
use App\Http\Resources\Applications\Employer\JobApplicationsResource;
use App\Queries\Applications\LegacyApplications;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function employerIndex(CompanyFilterRequest $request, LegacyApplications $applications): JsonResponse
    {
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $request->companyId());

        if (! $company || ! CompanyAccess::hasAbility($user, $company, CompanyAccess::APPLICATIONS_VIEW)) {
            return response()->json(['message' => __('jobboard_messages.company_profile_missing')], 403);
        }

        return response()->json(JobApplicationsResource::collection($applications->employerJobs($user, $company)));
    }

    public function seekerIndex(Request $request, LegacyApplications $applications): JsonResponse
    {
        return response()->json(ApplicationSummaryResource::collection($applications->seekerApplications($request->user())));
    }

    public function store(SubmitApplicationRequest $request, string $id, SubmitApplication $submit): JsonResponse
    {
        $data = ApplicationSubmission::fromValidated($request->safe()->except('resume'), $request->resumeSource());
        $result = $submit->handle($request->user(), $id, $data);

        return match ($result) {
            ApplicationSubmissionFailure::Closed => response()->json(['message' => __('jobboard_validation.applications_closed')], 422),
            ApplicationSubmissionFailure::External => response()->json(['message' => __('jobboard_validation.applications_external')], 422),
            ApplicationSubmissionFailure::Duplicate => response()->json(['message' => __('jobboard_messages.application_duplicate')], 409),
            default => response()->json([
                'message' => __('jobboard_messages.application_submitted'),
                'application' => new ApplicationSummaryResource($result),
            ], 201),
        };
    }
}
