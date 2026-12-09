<?php

use App\Http\Controllers\Applications\ApplicationController;
use App\Http\Controllers\Applications\ApplicationResumeController;
use App\Http\Routing\RouteId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/candidate')->middleware('role:candidate')->group(function () {
    Route::post('jobs/{id}/apply', [ApplicationController::class, 'store'])->where(RouteId::constraints('id'))->name('audience.candidate.apply');
    Route::get('applications/{application}/resume', [ApplicationResumeController::class, 'candidateDownload'])->where(RouteId::constraints('application'))->name('audience.candidate.application-resume');
});
