<?php

namespace App\Http\Controllers\Candidates\Candidate;

use App\Http\Resources\Candidates\CandidateDashboardResource;
use App\Queries\Candidates\CandidateDashboard;
use Illuminate\Http\Request;

class DashboardController
{
    public function __invoke(Request $request, CandidateDashboard $dashboard): CandidateDashboardResource
    {
        return new CandidateDashboardResource($dashboard($request->user()));
    }
}
