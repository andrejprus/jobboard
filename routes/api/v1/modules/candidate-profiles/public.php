<?php

use App\Http\Controllers\CandidateProfiles\Candidate\ProfileAssetController;
use App\Http\Controllers\Candidates\CandidateController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::get('candidates/{candidate}', [CandidateController::class, 'publicShow'])->where(RouteId::constraints('candidate'))->name('candidates.show');

Route::get('candidates/{candidate}/avatar', [ProfileAssetController::class, 'publicAvatar'])->where(RouteId::constraints('candidate'))->name('candidate-avatar');
Route::get('candidates/{candidate}/cover', [ProfileAssetController::class, 'publicCover'])->where(RouteId::constraints('candidate'))->name('candidate-cover');

Route::get('candidates/{candidate}/portfolio/{id}/assets/{asset}', [ProfileAssetController::class, 'publicPortfolio'])
    ->where(RouteId::constraints('candidate', 'id'))->whereUuid('asset')->name('candidate-portfolio.asset');
