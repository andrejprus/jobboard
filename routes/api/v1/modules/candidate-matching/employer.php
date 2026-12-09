<?php

use App\Http\Controllers\Candidates\CandidateController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:candidates.search')->group(function () {
    Route::get('/jobs/{id}/matches', [CandidateController::class, 'match'])->where(RouteId::constraints('id'))->name('jobs.matches');
});
