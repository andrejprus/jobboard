<?php

namespace App\Http\Controllers\Applications\Candidate;

use App\Actions\JobOffers\WithdrawApplication;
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
        return ApplicationResource::collection(
            $applications->page($request->user(), $request->validated('job_id'), $request->pageNumber())->withQueryString(),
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
