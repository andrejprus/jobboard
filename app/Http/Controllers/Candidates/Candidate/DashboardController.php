<?php

namespace App\Http\Controllers\Candidates\Candidate;

use App\Http\Resources\Candidates\CandidateDashboardResource;
use App\Http\Resources\Candidates\CandidateStatisticsResource;
use App\Queries\Candidates\CandidateDashboard;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Http\Request;

class DashboardController
{
    public function __invoke(Request $request, CandidateDashboard $dashboard): CandidateDashboardResource
    {
        return new CandidateDashboardResource($dashboard($request->user()));
    }

    public function statistics(Request $request): CandidateStatisticsResource
    {
        return new CandidateStatisticsResource(CandidateActivity::stats($request->user()));
    }
}
