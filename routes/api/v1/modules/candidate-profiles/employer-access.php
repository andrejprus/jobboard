<?php

use App\Http\Controllers\CandidateProfiles\Candidate\ProfileAssetController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/employer')->middleware('role:employer')->group(function () {
    Route::get('candidates/{candidate}/avatar', [ProfileAssetController::class, 'employerAvatar'])
        ->where(RouteId::constraints('candidate'))->name('audience.employer.candidate-avatar');
    Route::get('candidates/{candidate}/cover', [ProfileAssetController::class, 'employerCover'])
        ->where(RouteId::constraints('candidate'))->name('audience.employer.candidate-cover');
    Route::get('candidates/{candidate}/portfolio/{id}/assets/{asset}', [ProfileAssetController::class, 'employerPortfolio'])
        ->where(RouteId::constraints('candidate', 'id'))->whereUuid('asset')->name('audience.employer.candidate-portfolio.asset');
});
