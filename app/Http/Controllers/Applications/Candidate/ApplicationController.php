<?php

namespace App\Http\Controllers\Applications\Candidate;

use App\Actions\JobOffers\WithdrawApplication;
use App\Enums\Applications\CandidateApplicationGroup;
use App\Http\Requests\Applications\ApplicationIndexRequest;
use App\Http\Resources\Applications\Candidate\ApplicationResource;
use App\Queries\Applications\CandidateApplications;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class ApplicationController
{
    public function index(ApplicationIndexRequest $request, CandidateApplications $applications): AnonymousResourceCollection
    {
        $input = $request->validated();

        return ApplicationResource::collection(
            $applications->page(
                $request->user(),
                isset($input['job_id']) ? (int) $input['job_id'] : null,
                $request->pageNumber(),
                isset($input['status_group']) ? CandidateApplicationGroup::from($input['status_group']) : null,
                isset($input['application_id']) ? (int) $input['application_id'] : null,
            )->withQueryString(),
        );
    }

    public function show(Request $request, CandidateApplications $applications, int $id): ApplicationResource
    {
        return new ApplicationResource($applications->detail($request->user(), $id));
    }

    public function withdraw(Request $request, WithdrawApplication $withdraw, int $id): ApplicationResource
    {
        $application = $withdraw->handle($request->user(), $id);
        CandidateApplications::prepare(new Collection([$application]));

        return new ApplicationResource($application);
    }
}
