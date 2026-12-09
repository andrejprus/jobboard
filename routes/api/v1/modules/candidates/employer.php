<?php

use App\Http\Controllers\Candidates\CandidateController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::middleware('can:candidates.search')->group(function () {
    Route::get('/candidate-search', [CandidateController::class, 'index'])->name('candidate-search');
    Route::get('/candidates/{candidate}', [CandidateController::class, 'show'])->where(RouteId::constraints('candidate'))->name('candidates.show');
    Route::post('/candidates/{candidate}/invite', [CandidateController::class, 'invite'])->where(RouteId::constraints('candidate'))->name('candidates.invite');
});
